<?php

namespace App\Observers;

use App\Models\Booking;
use App\Services\ConversationManager;

class BookingConversationObserver
{
    public function __construct(private readonly ConversationManager $conversations) {}

    public function created(Booking $booking): void
    {
        $this->ensureWhenPaid($booking);
    }

    public function updated(Booking $booking): void
    {
        if ($booking->wasChanged(['status', 'payment_status', 'amount_paid', 'amount_refunded', 'protection_status'])) {
            $this->ensureWhenPaid($booking);
        }
    }

    private function ensureWhenPaid(Booking $booking): void
    {
        if ($this->conversations->eligibleForBooking($booking)
            && $booking->vendor()->whereNotNull('user_id')->exists()) {
            $this->conversations->ensureForBooking($booking);
        }
    }
}
