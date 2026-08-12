<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Media;
use App\Models\Vendor;
use App\Services\ActivityNotifier;
use App\Services\MarketplaceBilling;
use App\Services\RefundService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookingDisputeController extends Controller
{
    public function all(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:open,under_review,resolved,closed'],
            'reason' => ['sometimes', 'in:service_scope,cancellation,vendor_no_show,customer_no_show,quality,payment,other'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = BookingDispute::query()
            ->when($request->user()->role === 'vendor', fn ($q) => $q->whereHas('booking.vendor', fn ($vendor) => $vendor->where('user_id', $request->user()->id)))
            ->when($request->user()->role === 'customer', fn ($q) => $q->whereHas('booking', fn ($booking) => $booking->where('user_id', $request->user()->id)))
            ->when(! in_array($request->user()->role, ['admin', 'vendor', 'customer'], true), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason))
            ->with([
                'opener:id,name,role',
                'resolver:id,name',
                'booking:id,reference,user_id,vendor_id,event_date,status,payment_status,amount_paid,amount_refunded,currency,protection_status',
                'booking.user:id,name',
                'booking.vendor:id,user_id,business_name',
                'refunds:id,booking_dispute_id,amount_minor,currency,status,requested_at,refunded_at',
            ])
            ->latest();

        return $query->paginate($filters['per_page'] ?? 20);
    }

    public function index(Request $request, Booking $booking)
    {
        $this->authorizeParty($request, $booking);

        return response()->json(['data' => $booking->disputes()->with(['opener:id,name,role', 'resolver:id,name', 'refunds'])->latest()->get()]);
    }

    public function store(Request $request, Booking $booking, ActivityNotifier $notifications)
    {
        $this->authorizeParty($request, $booking);
        abort_unless($booking->amount_paid > 0, 409, 'A dispute requires a paid booking.');
        abort_if($booking->disputes()->whereIn('status', ['open', 'under_review'])->exists(), 409, 'This booking already has an open dispute.');
        $data = $request->validate([
            'reason' => ['required', 'in:service_scope,cancellation,vendor_no_show,customer_no_show,quality,payment,other'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'evidence_media_ids' => ['sometimes', 'array', 'max:10'],
            'evidence_media_ids.*' => ['integer', 'exists:media,id'],
        ]);
        $evidenceIds = array_values(array_unique($data['evidence_media_ids'] ?? []));
        if ($evidenceIds && Media::whereIn('id', $evidenceIds)
            ->where('mediable_type', Vendor::class)->where('mediable_id', $booking->vendor_id)->count() !== count($evidenceIds)) {
            abort(403, 'Evidence media must belong to this booking vendor.');
        }
        $dispute = $booking->disputes()->create([
            ...$data, 'reference' => 'DSP-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
            'opened_by' => $request->user()->id,
        ]);
        $booking->update(['protection_status' => 'disputed']);
        $notifications->bookingParties($booking, 'dispute_opened', 'Booking dispute opened', "Dispute {$dispute->reference} was opened for booking {$booking->reference}.", $request->user()->id, ['reason' => $dispute->reason]);
        $notifications->admins('dispute_opened', 'New dispute needs review', "Dispute {$dispute->reference} was opened for booking {$booking->reference}.", '/admin/disputes/'.$dispute->id, 'booking_dispute', $dispute->id);

        return response()->json(['data' => $dispute], 201);
    }

    public function resolve(Request $request, BookingDispute $bookingDispute, MarketplaceBilling $billing, RefundService $refunds, ActivityNotifier $notifications)
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless(in_array($bookingDispute->status, ['open', 'under_review']), 409, 'This dispute is closed.');
        $data = $request->validate([
            'resolution' => ['required', 'in:refund_approved,payout_released,no_action'],
            'notes' => ['required', 'string', 'min:10', 'max:5000'],
            'refund_amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);
        if ($data['resolution'] === 'refund_approved') {
            $created = $refunds->request(
                $bookingDispute->booking,
                $request->user(),
                $data['notes'],
                isset($data['refund_amount']) ? (float) $data['refund_amount'] : null,
                $bookingDispute,
            );
            $pending = collect($created)->contains(fn ($refund) => $refund->status === 'pending');
            $bookingDispute->update([
                'status' => $pending ? 'under_review' : 'resolved', 'resolution' => 'refund_approved',
                'resolution_notes' => $data['notes'], 'resolved_by' => $request->user()->id,
                'resolved_at' => $pending ? null : now(),
            ]);

            $notifications->bookingParties($bookingDispute->booking, 'dispute_resolved', 'Dispute decision recorded', "A refund was approved for dispute {$bookingDispute->reference}.", null, ['resolution' => 'refund_approved']);

            return response()->json(['data' => $bookingDispute->fresh(), 'refunds' => $created], $pending ? 202 : 200);
        } elseif ($data['resolution'] === 'payout_released') {
            $bookingDispute->booking->update(['protection_status' => 'protected']);
            $billing->releasePayout($bookingDispute->booking);
        } elseif ($data['resolution'] === 'no_action') {
            $bookingDispute->booking->update(['protection_status' => 'protected']);
        }
        $bookingDispute->update([
            'status' => 'resolved', 'resolution' => $data['resolution'], 'resolution_notes' => $data['notes'],
            'resolved_by' => $request->user()->id, 'resolved_at' => now(),
        ]);
        $notifications->bookingParties($bookingDispute->booking, 'dispute_resolved', 'Dispute resolved', "Dispute {$bookingDispute->reference} was resolved.", null, ['resolution' => $data['resolution']]);

        return response()->json(['data' => $bookingDispute->fresh()]);
    }

    public function refund(Request $request, Booking $booking, RefundService $refunds)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'min:0.01'], 'reason' => ['required', 'string', 'min:10', 'max:255']]);
        $created = $refunds->request($booking, $request->user(), $data['reason'], isset($data['amount']) ? (float) $data['amount'] : null);

        return response()->json(['data' => $created], collect($created)->contains(fn ($refund) => $refund->status === 'pending') ? 202 : 201);
    }

    public function payout(Request $request, Booking $booking, MarketplaceBilling $billing)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $billing->releasePayout($booking);

        return response()->json(['data' => $booking->fresh()]);
    }

    private function authorizeParty(Request $request, Booking $booking): void
    {
        abort_unless($request->user()->role === 'admin' || $booking->user_id === $request->user()->id || $booking->vendor->user_id === $request->user()->id, 404);
    }
}
