<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;

/** Confirmed reservations (Deliverable 3 §7). Commission is computed by BookingObserver. */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::query()->with('vendor:id,business_name,slug')->latest();

        if ($request->user()->role === 'vendor') {
            $query->whereHas('vendor', fn ($v) => $v->where('user_id', $request->user()->id));
        } else {
            $query->where('user_id', $request->user()->id);
        }
        $query->when($request->query('status'), fn ($q, $s) => $s === 'upcoming'
            ? $q->where('event_date', '>=', now())
            : $q->where('status', $s));

        return $query->paginate(20);
    }

    public function show(Request $request, Booking $booking)
    {
        $this->authorizeOwner($request, $booking);

        return response()->json(['data' => $booking->load('vendor:id,business_name', 'package:id,name')]);
    }

    /** Mark the event done — fires the commission/ROI engine (BookingObserver). */
    public function complete(Request $request, Booking $booking)
    {
        abort_unless($request->user()->role === 'admin' || $booking->vendor->user_id === $request->user()->id, 404);
        abort_unless(in_array($booking->status, ['confirmed', 'deposit_paid']), 409, 'Only a confirmed booking can be completed.');
        $booking->update(['status' => 'completed']);

        return response()->json(['data' => $booking->fresh()]);
    }

    public function cancel(Request $request, Booking $booking)
    {
        $this->authorizeOwner($request, $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        abort_if(in_array($booking->status, ['completed', 'cancelled']), 409, 'This booking can no longer be cancelled.');

        $booking->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $data['reason'] ?? null]);
        if ($booking->payment_status !== 'unpaid') {
            $booking->update(['protection_status' => 'disputed']);
        }

        return response()->json(['data' => $booking]);
    }

    private function authorizeOwner(Request $request, Booking $booking): void
    {
        abort_unless(
            $booking->user_id === $request->user()->id || $booking->vendor->user_id === $request->user()->id,
            404
        );
    }
}
