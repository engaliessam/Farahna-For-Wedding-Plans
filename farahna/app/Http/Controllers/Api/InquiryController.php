<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInquiryRequest;
use App\Models\AvailabilitySlot;
use App\Models\Inquiry;
use App\Models\Vendor;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class InquiryController extends Controller
{
    /** List the current user's inquiries (or a vendor's incoming inquiries). */
    public function index(Request $request)
    {
        $query = Inquiry::query()->with('vendor:id,business_name,slug')->latest();

        if ($request->user()->role === 'vendor') {
            $query->whereHas('vendor', fn ($v) => $v->where('user_id', $request->user()->id));
        } else {
            $query->where('user_id', $request->user()->id);
        }

        $query->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return $query->paginate(20);
    }

    /** Create a lead. Date-availability is checked before persisting. */
    public function store(StoreInquiryRequest $request, Notifier $notifier)
    {
        $data = $request->validated();

        // Guard against fully-booked dates (Deliverable 4, US-C-10).
        if (! empty($data['event_date'])) {
            $booked = AvailabilitySlot::where('vendor_id', $data['vendor_id'])
                ->whereDate('date', $data['event_date'])
                ->where('status', 'booked')
                ->where(fn ($q) => $q->where('time_slot', $data['time_slot'])->orWhere('time_slot', 'full_day'))
                ->exists();

            abort_if($booked, 409, 'The selected date is no longer available.');
        }

        $inquiry = Inquiry::create([
            ...$data,
            'reference' => 'INQ-'.now()->year.'-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
            'user_id' => $request->user()->id,
            'contact_phone' => $data['contact_phone'] ?? $request->user()->phone,
            'status' => 'new',
            'source' => $request->header('X-Client', 'web'),
        ]);

        // WhatsApp-first: notify the vendor of the new lead (logs in dev).
        $vendor = Vendor::find($data['vendor_id']);
        if ($vendor) {
            $when = $inquiry->event_date ? Carbon::parse($inquiry->event_date)->toDateString() : 'a flexible date';
            $guests = $inquiry->guest_count ? ", ~{$inquiry->guest_count} guests" : '';
            $notifier->whatsapp(
                $vendor->whatsapp ?: $vendor->phone,
                "New Farahna inquiry {$inquiry->reference}: {$inquiry->event_type} on {$when}{$guests}. "
                ."Contact: {$inquiry->contact_phone}. Open your Farahna console to reply."
            );
        }

        return response()->json(['data' => $inquiry->load('vendor:id,business_name')], 201);
    }
}
