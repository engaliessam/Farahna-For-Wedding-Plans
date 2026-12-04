<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public function __construct(private PaymentService $gateway, private MarketplaceBilling $billing, private ActivityNotifier $notifications) {}

    public function refundableAmount(Booking $booking, ?BookingDispute $dispute = null): float
    {
        if ($booking->protection_status === 'released' || $booking->payout_released_at) {
            return 0;
        }
        $alreadyRefunded = (float) $booking->amount_refunded
            + PaymentRefund::whereHas('payment', fn ($query) => $query->where('booking_id', $booking->id))->where('status', 'pending')->sum('amount_minor') / 100;
        $remaining = max(0, (float) $booking->amount_paid - $alreadyRefunded);
        if ($remaining <= 0) {
            return 0;
        }

        if (in_array($dispute?->reason, ['vendor_no_show', 'payment'], true)) {
            return $remaining;
        }
        if ($booking->confirmed_at?->diffInHours(now()) <= (int) data_get($booking->cancellation_policy_snapshot, 'cooling_off_hours', 24)) {
            return $remaining;
        }

        $days = now()->startOfDay()->diffInDays($booking->event_date, false);
        $tiers = data_get($booking->cancellation_policy_snapshot, 'tiers', config('marketplace.cancellation_policy.tiers'));
        foreach ($tiers as $tier) {
            if ($days >= (int) $tier['minimum_days_before_event']) {
                $policyMaximum = (float) $booking->amount_paid * (float) $tier['refund_percent'] / 100;

                return round(min($remaining, max(0, $policyMaximum - $alreadyRefunded)), 2);
            }
        }

        return 0;
    }

    /** @return array<int, PaymentRefund> */
    public function request(Booking $booking, User $admin, string $reason, ?float $requestedAmount = null, ?BookingDispute $dispute = null): array
    {
        $refunds = DB::transaction(function () use ($booking, $admin, $reason, $requestedAmount, $dispute) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $allowed = $this->refundableAmount($booking, $dispute);
            $amount = $requestedAmount ?? $allowed;
            if ($amount <= 0 || $amount > $allowed) {
                throw ValidationException::withMessages(['amount' => ["Refund must be greater than zero and no more than EGP {$allowed} under the booking policy."]]);
            }

            $remainingMinor = (int) round($amount * 100);
            $refunds = [];
            $payments = Payment::where('booking_id', $booking->id)->where('status', 'paid')->orderByDesc('paid_at')->lockForUpdate()->get();
            foreach ($payments as $payment) {
                if ($remainingMinor <= 0) {
                    break;
                }
                $usedMinor = (int) PaymentRefund::where('payment_id', $payment->id)->whereIn('status', ['pending', 'succeeded'])->sum('amount_minor');
                $availableMinor = max(0, (int) $payment->amount_minor - $usedMinor);
                $partMinor = min($remainingMinor, $availableMinor);
                if ($partMinor <= 0) {
                    continue;
                }

                $refund = PaymentRefund::create([
                    'payment_id' => $payment->id, 'request_key' => (string) Str::uuid(), 'requested_by' => $admin->id,
                    'booking_dispute_id' => $dispute?->id, 'provider_ref' => 'pending-'.Str::uuid(),
                    'amount_minor' => $partMinor, 'currency' => $payment->currency, 'status' => 'pending',
                    'reason' => $reason, 'requested_at' => now(),
                ]);
                $refunds[] = $refund;
                $remainingMinor -= $partMinor;
            }
            if ($remainingMinor > 0) {
                throw ValidationException::withMessages(['amount' => ['The requested refund exceeds the remaining paid transaction balance.']]);
            }

            return $refunds;
        }, 3);

        foreach ($refunds as $refund) {
            try {
                $result = $this->gateway->refund($refund->payment, $refund->amount_minor);
                if ($result['mode'] === 'test') {
                    $this->completeTestRefund($refund, $result);
                } else {
                    $refund->update(['provider_ref' => $result['provider_ref'] ?? $refund->provider_ref, 'meta' => $result]);
                }
            } catch (\Throwable $error) {
                $refund->update(['status' => 'failed', 'failure_reason' => mb_substr($error->getMessage(), 0, 500)]);
                throw ValidationException::withMessages(['refund' => ['The gateway rejected the refund request: '.$error->getMessage()]]);
            }
        }

        $result = collect($refunds)->map->fresh()->all();
        $total = collect($result)->sum(fn (PaymentRefund $refund) => $refund->amount_minor) / 100;
        $status = collect($result)->contains(fn (PaymentRefund $refund) => $refund->status === 'pending') ? 'submitted' : 'completed';
        try {
            $this->notifications->bookingParties(
                $booking->fresh(),
                $status === 'completed' ? 'refund_completed' : 'refund_submitted',
                $status === 'completed' ? 'Refund completed' : 'Refund submitted',
                'An EGP '.number_format($total, 2)." refund for booking {$booking->reference} was {$status}.",
                null,
                ['amount' => $total, 'currency' => 'EGP', 'status' => $status],
            );
        } catch (\Throwable $error) {
            Log::warning('Refund notification failed after refund state committed.', [
                'booking_id' => $booking->id,
                'error' => $error->getMessage(),
            ]);
        }

        return $result;
    }

    private function completeTestRefund(PaymentRefund $refund, array $gatewayResult): void
    {
        $bookingId = $refund->payment->booking_id;

        DB::transaction(function () use ($refund, $gatewayResult, $bookingId): void {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $refund = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            $refund->update([
                'provider_ref' => $gatewayResult['provider_ref'] ?? $refund->provider_ref,
                'meta' => $gatewayResult,
                'status' => 'succeeded',
                'refunded_at' => now(),
                'failure_reason' => null,
            ]);
            $this->billing->recordRefund($refund);

            $booking->refresh();
            if ((float) $booking->amount_paid > 0
                && (float) $booking->amount_refunded >= (float) $booking->amount_paid) {
                $booking->update([
                    'status' => 'refunded',
                    'payment_status' => 'refunded',
                    'protection_status' => 'refunded',
                ]);
            }
        }, 3);
    }
}
