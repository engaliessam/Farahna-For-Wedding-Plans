<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingDisputeResource;
use App\Http\Resources\DisputeEvidenceResource;
use App\Http\Resources\RefundResource;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\DisputeEvidence;
use App\Models\PaymentRefund;
use App\Services\ActivityNotifier;
use App\Services\AuditTrail;
use App\Services\MarketplaceBilling;
use App\Services\RefundService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingDisputeController extends Controller
{
    public function all(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:open,under_review,resolved,rejected'],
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
                'evidence.uploader:id,name',
            ])->latest();

        return BookingDisputeResource::collection($query->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function index(Request $request, Booking $booking)
    {
        $this->authorizeParty($request, $booking);
        $disputes = $booking->disputes()->with([
            'opener:id,name,role', 'resolver:id,name',
            'refunds:id,booking_dispute_id,amount_minor,currency,status,requested_at,refunded_at',
            'evidence.uploader:id,name',
        ])->latest()->paginate(20);

        return BookingDisputeResource::collection($disputes);
    }

    public function store(Request $request, Booking $booking, ActivityNotifier $notifications, AuditTrail $audit)
    {
        $this->authorizeParty($request, $booking);
        $data = $request->validate([
            'reason' => ['required', 'in:service_scope,cancellation,vendor_no_show,customer_no_show,quality,payment,other'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
        ]);
        $dispute = DB::transaction(function () use ($request, $booking, $data, $audit) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless((float) $booking->amount_paid > (float) $booking->amount_refunded, 409, 'A dispute requires protected paid funds.');
            abort_if($booking->payout_released_at || $booking->protection_status === 'released', 409, 'Released funds can no longer enter a new dispute.');
            $windowDays = (int) config('marketplace.cancellation_policy.dispute_window_days_after_event', 3);
            $deadline = $booking->event_date?->copy()->endOfDay()->addDays($windowDays);
            abort_if(! $deadline || now()->isAfter($deadline), 409, "The {$windowDays}-day post-event dispute window has closed.");
            abort_if($booking->disputes()->whereIn('status', ['open', 'under_review'])->exists(), 409, 'This booking already has an open dispute.');
            $dispute = $booking->disputes()->create([
                'reference' => 'DSP-'.strtoupper(substr((string) Str::ulid(), -20)),
                'reason' => $data['reason'],
                'description' => $data['description'],
                'opened_by' => $request->user()->id,
            ]);
            $booking->update(['protection_status' => 'disputed']);
            $audit->record('dispute.opened', $dispute, $request, [
                'booking_id' => $booking->id,
                'reason' => $data['reason'],
            ]);

            return $dispute;
        }, 3);
        try {
            $booking = $booking->fresh();
            $notifications->bookingParties($booking, 'dispute_opened', 'Booking dispute opened', "Dispute {$dispute->reference} was opened for booking {$booking->reference}.", $request->user()->id, ['reason' => $dispute->reason]);
            $notifications->admins('dispute_opened', 'New dispute needs review', "Dispute {$dispute->reference} was opened for booking {$booking->reference}.", '/admin/disputes/'.$dispute->id, 'booking_dispute', $dispute->id);
        } catch (\Throwable $error) {
            report($error);
        }

        return (new BookingDisputeResource($dispute->load('opener:id,name,role')))->response()->setStatusCode(201);
    }

    public function storeEvidence(Request $request, BookingDispute $bookingDispute)
    {
        $this->authorizeParty($request, $bookingDispute->booking);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf,text/plain'],
        ]);
        $totalBytes = collect($data['files'])->sum(fn ($file) => (int) $file->getSize());
        abort_if($totalBytes > 25 * 1024 * 1024, 422, 'Evidence uploads cannot exceed 25 MB in one request.');
        $disk = config('filesystems.default');
        $userId = $request->user()->id;
        $planned = collect($data['files'])->map(function ($file) use ($bookingDispute, $disk, $userId) {
            $extension = $file->guessExtension() ?: 'bin';

            return [
                'file' => $file,
                'uploaded_by' => $userId,
                'storage_disk' => $disk,
                'storage_path' => 'disputes/'.$bookingDispute->id.'/'.Str::uuid().'.'.$extension,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => (string) $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'scan_status' => 'pending',
            ];
        });

        $created = DB::transaction(function () use ($bookingDispute, $planned) {
            $dispute = BookingDispute::query()->lockForUpdate()->findOrFail($bookingDispute->id);
            abort_unless(in_array($dispute->status, ['open', 'under_review'], true), 409, 'Evidence cannot be added to a closed dispute.');
            abort_if($dispute->evidence()->count() + $planned->count() > 10, 422, 'A dispute can contain at most ten evidence files.');

            $hashes = $planned->pluck('sha256');
            if ($hashes->duplicates()->isNotEmpty() || $dispute->evidence()->whereIn('sha256', $hashes)->exists()) {
                throw ValidationException::withMessages([
                    'files' => ['The same evidence file cannot be attached more than once.'],
                ]);
            }

            return $planned->map(fn (array $record) => $dispute->evidence()->create(
                collect($record)->except('file')->all()
            ));
        }, 3);

        try {
            foreach ($created->values() as $index => $evidence) {
                $file = $planned->values()->get($index)['file'];
                $written = Storage::disk($evidence->storage_disk)->putFileAs(
                    dirname($evidence->storage_path),
                    $file,
                    basename($evidence->storage_path),
                    ['visibility' => 'private'],
                );
                abort_unless($written, 503, 'Evidence storage is unavailable.');
            }
        } catch (\Throwable $error) {
            foreach ($created as $evidence) {
                Storage::disk($evidence->storage_disk)->delete($evidence->storage_path);
            }
            DisputeEvidence::query()->whereKey($created->pluck('id'))->delete();
            throw $error;
        }

        return DisputeEvidenceResource::collection($created)->response()->setStatusCode(201);
    }

    public function evidenceContent(Request $request, DisputeEvidence $disputeEvidence)
    {
        $this->authorizeParty($request, $disputeEvidence->dispute->booking);
        $disk = Storage::disk($disputeEvidence->storage_disk);
        abort_unless($disk->exists($disputeEvidence->storage_path), 404);

        return $disk->download($disputeEvidence->storage_path, $disputeEvidence->original_name, [
            'Content-Type' => $disputeEvidence->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function resolve(Request $request, BookingDispute $bookingDispute, MarketplaceBilling $billing, RefundService $refunds, ActivityNotifier $notifications, AuditTrail $audit)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'resolution' => ['required', 'in:refund_approved,payout_released,no_action'],
            'notes' => ['required', 'string', 'min:10', 'max:5000'],
            'refund_amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);
        if ($data['resolution'] === 'refund_approved') {
            DB::transaction(function () use ($request, $bookingDispute, $data, $audit) {
                $dispute = BookingDispute::query()->lockForUpdate()->findOrFail($bookingDispute->id);
                abort_unless(in_array($dispute->status, ['open', 'under_review'], true), 409, 'This dispute is closed.');
                abort_if($dispute->resolution && $dispute->resolution !== 'refund_approved', 409, 'A different final decision has already been recorded.');
                abort_if($dispute->refunds()->where('status', 'pending')->exists(), 409, 'A gateway refund is already pending.');
                $dispute->update([
                    'status' => 'under_review',
                    'resolution' => 'refund_approved',
                    'resolution_notes' => $data['notes'],
                    'resolved_by' => $request->user()->id,
                    'resolved_at' => null,
                ]);
                $audit->record('dispute.refund_approved', $dispute, $request, ['notes' => $data['notes']]);
            }, 3);
            $created = $refunds->request(
                $bookingDispute->booking,
                $request->user(),
                $data['notes'],
                isset($data['refund_amount']) ? (float) $data['refund_amount'] : null,
                $bookingDispute,
            );
            $pending = collect($created)->contains(fn ($refund) => $refund->status === 'pending');
            $bookingDispute->update(['status' => $pending ? 'under_review' : 'resolved', 'resolved_at' => $pending ? null : now()]);

            return response()->json([
                'data' => new BookingDisputeResource($bookingDispute->fresh()),
                'refunds' => RefundResource::collection(collect($created)),
            ], $pending ? 202 : 200);
        }

        $bookingDispute = DB::transaction(function () use ($request, $bookingDispute, $data, $billing, $audit) {
            $dispute = BookingDispute::query()->lockForUpdate()->findOrFail($bookingDispute->id);
            abort_unless(in_array($dispute->status, ['open', 'under_review'], true) && ! $dispute->resolution, 409, 'This dispute already has a decision.');
            $booking = Booking::query()->lockForUpdate()->findOrFail($dispute->booking_id);
            abort_if(PaymentRefund::whereHas('payment', fn ($query) => $query->where('booking_id', $booking->id))->where('status', 'pending')->exists(), 409, 'A pending refund must settle before this decision.');
            $booking->update(['protection_status' => 'protected']);
            if ($data['resolution'] === 'payout_released') {
                $billing->releasePayout($booking);
            }
            $dispute->update([
                'status' => 'resolved',
                'resolution' => $data['resolution'],
                'resolution_notes' => $data['notes'],
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);
            $audit->record('dispute.resolved', $dispute, $request, [
                'resolution' => $data['resolution'], 'notes' => $data['notes'],
            ]);

            return $dispute;
        }, 3);
        try {
            $notifications->bookingParties($bookingDispute->booking, 'dispute_resolved', 'Dispute resolved', "Dispute {$bookingDispute->reference} was resolved.", null, ['resolution' => $data['resolution']]);
        } catch (\Throwable $error) {
            report($error);
        }

        return new BookingDisputeResource($bookingDispute->fresh());
    }

    public function refund(Request $request, Booking $booking, RefundService $refunds)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'min:0.01'], 'reason' => ['required', 'string', 'min:10', 'max:255']]);
        $created = $refunds->request($booking, $request->user(), $data['reason'], isset($data['amount']) ? (float) $data['amount'] : null);

        return RefundResource::collection(collect($created))->response()
            ->setStatusCode(collect($created)->contains(fn ($refund) => $refund->status === 'pending') ? 202 : 201);
    }

    public function payout(Request $request, Booking $booking, MarketplaceBilling $billing)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $billing->releasePayout($booking);

        return response()->json(['data' => $booking->fresh()]);
    }

    private function authorizeParty(Request $request, Booking $booking): void
    {
        abort_unless(
            $request->user()->role === 'admin'
                || $booking->user_id === $request->user()->id
                || $booking->vendor->user_id === $request->user()->id,
            404
        );
    }
}
