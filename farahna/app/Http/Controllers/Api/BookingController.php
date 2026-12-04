<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingDetailResource;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingWorkflow;
use Illuminate\Http\Request;

/** Confirmed reservations (Deliverable 3 §7). Commission is computed by BookingObserver. */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:upcoming,pending,confirmed,deposit_paid,completed,cancelled,refunded'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = Booking::query()->with([
            'vendor:id,business_name,slug,user_id',
            'user:id,name',
            'package:id,name',
        ])->latest();

        if ($request->user()->role === 'vendor') {
            $query->whereHas('vendor', fn ($v) => $v->where('user_id', $request->user()->id));
        } else {
            $query->where('user_id', $request->user()->id);
        }
        $query->when($filters['status'] ?? null, fn ($q, $status) => $status === 'upcoming'
            ? $q->whereDate('event_date', '>=', today())->whereIn('status', ['pending', 'confirmed', 'deposit_paid'])
            : $q->where('status', $status));

        return BookingResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    public function show(Request $request, Booking $booking)
    {
        $this->authorizeOwner($request, $booking);

        return new BookingDetailResource($booking->load('vendor:id,business_name,slug,user_id', 'user:id,name', 'package:id,name'));
    }

    /** Mark the event done — fires the commission/ROI engine (BookingObserver). */
    public function complete(Request $request, Booking $booking, BookingWorkflow $workflow)
    {
        $this->authorizeCompletion($request, $booking);

        return new BookingResource($workflow->complete($booking, $request->user())
            ->load('vendor:id,business_name,slug,user_id', 'user:id,name', 'package:id,name'));
    }

    public function cancel(Request $request, Booking $booking, BookingWorkflow $workflow)
    {
        $this->authorizeOwner($request, $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return new BookingResource($workflow->cancel($booking, $request->user(), $data['reason'] ?? null)
            ->load('vendor:id,business_name,slug,user_id', 'user:id,name', 'package:id,name'));
    }

    private function authorizeOwner(Request $request, Booking $booking): void
    {
        $booking->loadMissing('vendor:id,user_id');
        abort_unless(
            $request->user()->role === 'admin'
                || $booking->user_id === $request->user()->id
                || $booking->vendor->user_id === $request->user()->id,
            404
        );
    }

    private function authorizeCompletion(Request $request, Booking $booking): void
    {
        $booking->loadMissing('vendor:id,user_id');
        abort_unless(
            $request->user()->role === 'admin' || $booking->vendor->user_id === $request->user()->id,
            404
        );
    }
}
