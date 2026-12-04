<?php

namespace App\Observers;

use App\Models\Booking;
use App\Models\CommissionAgreement;
use App\Models\CommissionRecord;
use App\Models\ReviewEligibility;

/**
 * Commission & ROI engine (Deliverable 2 §6, Deliverable 6 §6.2).
 *
 * Rule: create a provisional commission snapshot when a booking is made. It
 * becomes billable only after a protected payment succeeds. Register this observer in
 * AppServiceProvider::boot()  ->  Booking::observe(BookingObserver::class);
 */
class BookingObserver
{
    /** Create the (not-yet-billable) commission record when a booking is made. */
    public function created(Booking $booking): void
    {
        $agreement = $booking->vendor->commissionAgreement;
        $subscription = $booking->vendor->activeSubscription()->first();
        $rate = $subscription?->commission_rate_snapshot ?? $agreement?->commission_rate ?? $booking->commission_rate ?? 10.00;
        $amount = round($booking->total_amount * $rate / 100, 2);

        $booking->forceFill(['commission_rate' => $rate, 'commission_amount' => $amount])->saveQuietly();

        CommissionRecord::updateOrCreate(
            ['booking_id' => $booking->id],
            [
                'vendor_id' => $booking->vendor_id,
                'booking_amount' => $booking->total_amount,
                'commission_rate' => $rate,
                'commission_amount' => $amount,
                'is_billable' => false,
                'roi_applied' => false,
                'status' => 'pending',
                'billing_month' => $booking->event_date?->format('Y-m'),
            ]
        );
    }

    /** When a booking completes, roll its value into ROI and flip the threshold. */
    public function updated(Booking $booking): void
    {
        if (! $booking->wasChanged('status') || $booking->status !== 'completed') {
            return;
        }

        ReviewEligibility::firstOrCreate(
            ['booking_id' => $booking->id, 'reviewer_id' => $booking->user_id],
            ['vendor_id' => $booking->vendor_id, 'eligible_at' => now()],
        );

        $record = CommissionRecord::query()->where('booking_id', $booking->id)->lockForUpdate()->first();
        if (! $record || $record->roi_applied) {
            return;
        }

        $agreement = CommissionAgreement::query()->where('vendor_id', $booking->vendor_id)->lockForUpdate()->first();
        if ($agreement) {
            $cumulative = round((float) $agreement->cumulative_revenue + (float) $booking->total_amount, 2);
            $reached = $cumulative + 0.00001 >= (float) $agreement->roi_threshold;
            $agreement->update([
                'cumulative_revenue' => $cumulative,
                'roi_reached' => $agreement->roi_reached || $reached,
                'roi_reached_at' => $agreement->roi_reached_at ?? ($reached ? now() : null),
                'billing_active' => $agreement->billing_active || $reached,
            ]);
        }
        $record->update(['roi_applied' => true]);

    }
}
