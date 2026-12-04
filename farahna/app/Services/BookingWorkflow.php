<?php

namespace App\Services;

use App\Models\AvailabilityHold;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class BookingWorkflow
{
    public function __construct(private readonly VendorCalendar $calendar) {}

    public function complete(Booking $booking, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $actor) {
            Vendor::query()->lockForUpdate()->findOrFail($booking->vendor_id);
            $booking = Booking::query()->with('vendor')->lockForUpdate()->findOrFail($booking->id);

            abort_unless($actor->role === 'admin' || $booking->vendor->user_id === $actor->id, 404);
            abort_unless(in_array($booking->status, ['confirmed', 'deposit_paid'], true), 409, 'Only a confirmed booking can be completed.');
            abort_if($booking->event_date->isAfter(today()), 409, 'A booking cannot be completed before its event date.');
            abort_unless((float) $booking->amount_paid > 0, 409, 'A booking requires a protected payment before completion.');

            // BookingObserver runs synchronously here, so both the status and the
            // review-eligibility row commit or roll back as one unit.
            $booking->update(['status' => 'completed']);

            return $booking->fresh();
        }, 3);
    }

    public function cancel(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $reason) {
            // Quote acceptance and payment settlement use this same vendor-first
            // ordering before touching a booking or its inventory rows.
            Vendor::query()->lockForUpdate()->findOrFail($booking->vendor_id);
            $booking = Booking::query()->with('vendor')->lockForUpdate()->findOrFail($booking->id);

            abort_unless(
                $actor->role === 'admin'
                    || $booking->user_id === $actor->id
                    || $booking->vendor->user_id === $actor->id,
                404,
            );
            abort_if(in_array($booking->status, ['completed', 'cancelled', 'refunded'], true), 409, 'This booking can no longer be cancelled.');

            $hasProtectedFunds = (float) $booking->amount_paid > (float) $booking->amount_refunded;
            $booking->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'protection_status' => $hasProtectedFunds ? 'disputed' : $booking->protection_status,
            ]);

            $hold = $booking->availability_hold_id
                ? AvailabilityHold::query()->lockForUpdate()->find($booking->availability_hold_id)
                : null;
            if ($hold && in_array($hold->status, ['active', 'converted'], true)) {
                $hold->update(['status' => 'released']);
            }

            $this->releaseOwnedSlots($booking, $hold);

            return $booking->fresh(['availabilityHold']);
        }, 3);
    }

    private function releaseOwnedSlots(Booking $booking, ?AvailabilityHold $ownHold): void
    {
        $slots = AvailabilitySlot::query()
            ->where('vendor_id', $booking->vendor_id)
            ->whereDate('date', $booking->event_date)
            ->whereIn('status', ['held', 'booked'])
            ->where(fn (Builder $query) => $this->calendar->overlap(
                $query,
                $booking->time_slot,
                $booking->starts_at,
                $booking->ends_at,
            ))
            ->lockForUpdate()
            ->get();

        foreach ($slots as $slot) {
            $anotherBookingOwnsSlot = Booking::query()
                ->where('vendor_id', $booking->vendor_id)
                ->whereDate('event_date', $booking->event_date)
                ->whereKeyNot($booking->id)
                ->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
                ->where(fn (Builder $query) => $this->calendar->overlap(
                    $query,
                    $slot->time_slot,
                    $slot->starts_at,
                    $slot->ends_at,
                ))
                ->lockForUpdate()
                ->first() !== null;

            $anotherHoldOwnsSlot = AvailabilityHold::query()->live()
                ->where('vendor_id', $booking->vendor_id)
                ->whereDate('event_date', $booking->event_date)
                ->when($ownHold, fn (Builder $query) => $query->whereKeyNot($ownHold->id))
                ->where(fn (Builder $query) => $this->calendar->overlap(
                    $query,
                    $slot->time_slot,
                    $slot->starts_at,
                    $slot->ends_at,
                ))
                ->lockForUpdate()
                ->first() !== null;

            if (! $anotherBookingOwnsSlot && ! $anotherHoldOwnsSlot) {
                $slot->update(['status' => 'available']);
            }
        }
    }
}
