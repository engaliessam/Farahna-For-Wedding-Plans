<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Support\Facades\DB;
use LogicException;

class ConversationManager
{
    public function eligibleForBooking(Booking $booking): bool
    {
        $booking = Booking::query()->find($booking->id);
        if (! $booking
            || ! in_array($booking->status, ['deposit_paid', 'confirmed', 'completed'], true)
            || ! in_array($booking->payment_status, ['partial', 'paid'], true)
            || $booking->protection_status !== 'protected'
            || (float) $booking->amount_paid <= (float) $booking->amount_refunded) {
            return false;
        }

        return $this->settledNetMinor($booking->id) > 0;
    }

    public function ensureForBooking(Booking $booking): Conversation
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::query()
                ->with('vendor:id,user_id')
                ->lockForUpdate()
                ->findOrFail($booking->id);
            abort_unless(
                $this->eligibleForBooking($booking),
                409,
                'Chat opens after a settled protected payment.',
            );
            $vendorUserId = $booking->vendor?->user_id;
            if (! $vendorUserId) {
                throw new LogicException('A booking conversation requires a vendor account owner.');
            }

            $participantIds = collect([$booking->user_id, $vendorUserId])->unique()->values();
            $conversation = Conversation::firstOrCreate(['booking_id' => $booking->id]);
            $conversation->participants()->syncWithoutDetaching($participantIds->all());

            DB::table('conversation_participants')
                ->where('conversation_id', $conversation->id)
                ->whereIn('user_id', $participantIds)
                ->update(['left_at' => null, 'updated_at' => now()]);
            DB::table('conversation_participants')
                ->where('conversation_id', $conversation->id)
                ->whereNotIn('user_id', $participantIds)
                ->whereNull('left_at')
                ->update(['left_at' => now(), 'updated_at' => now()]);

            return $conversation->fresh();
        }, 3);
    }

    private function settledNetMinor(int $bookingId): int
    {
        $paidMinor = Payment::query()
            ->where('booking_id', $bookingId)
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->get(['amount', 'amount_minor'])
            ->sum(fn (Payment $payment) => $payment->amount_minor
                ?? (int) round((float) $payment->amount * 100));
        $refundedMinor = PaymentRefund::query()
            ->where('status', 'succeeded')
            ->whereNotNull('refunded_at')
            ->whereHas('payment', fn ($query) => $query->where('booking_id', $bookingId))
            ->sum('amount_minor');

        return (int) $paidMinor - (int) $refundedMinor;
    }
}
