<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CommissionRecord;
use App\Models\FinancialLedgerEntry;
use App\Models\FinancialLedgerTransaction;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketplaceBilling
{
    public function commissionRateFor(Booking $booking): float
    {
        $agreement = $booking->vendor->commissionAgreement;
        if ($agreement && ! $agreement->billing_active) {
            return 0.0;
        }
        $subscription = $booking->vendor->activeSubscription()->with('plan')->first();

        if ($subscription) {
            return (float) $subscription->commission_rate_snapshot;
        }

        // A stale agreement must never preserve a paid-plan rate after the
        // subscription period ends but before the expiry scheduler runs.
        return (float) (SubscriptionPlan::query()->where('code', 'starter')->value('commission_rate') ?? 10);
    }

    public function protect(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $booking = Booking::query()->with('vendor')->lockForUpdate()->findOrFail($booking->id);
            $rate = $this->commissionRateFor($booking);
            $fee = round((float) $booking->total_amount * $rate / 100, 2);

            Payment::where('booking_id', $booking->id)->where('status', 'paid')->orderBy('id')->get()
                ->each(fn (Payment $payment) => $this->recordPayment($booking, $payment, $fee));

            $paid = (float) Payment::where('booking_id', $booking->id)->where('status', 'paid')->sum('amount');
            $refunded = (float) PaymentRefund::whereHas('payment', fn ($query) => $query->where('booking_id', $booking->id))
                ->where('status', 'succeeded')->sum('amount_minor') / 100;
            $vendorPayable = $this->accountBalance($booking->id, 'vendor_payable');
            $earnedPlatformFee = max(0, $this->accountBalance($booking->id, 'platform_revenue'));
            $protectionStatus = match (true) {
                $refunded >= $paid && $paid > 0 => 'refunded',
                $booking->protection_status === 'disputed' => 'disputed',
                $booking->protection_status === 'released' => 'released',
                default => 'protected',
            };

            $booking->forceFill([
                'commission_rate' => $rate,
                'commission_amount' => $fee,
                'platform_fee_amount' => min($fee, $earnedPlatformFee),
                'amount_paid' => $paid,
                'amount_refunded' => $refunded,
                'vendor_payout_amount' => max(0, $vendorPayable),
                'protection_status' => $protectionStatus,
                'payout_available_at' => $booking->event_date?->copy()->endOfDay()->addDays(
                    (int) config('marketplace.cancellation_policy.payout_delay_days_after_event', 3)
                ),
            ])->saveQuietly();

            $billableCommission = min($fee, $earnedPlatformFee);
            CommissionRecord::updateOrCreate(['booking_id' => $booking->id], [
                'vendor_id' => $booking->vendor_id,
                'booking_amount' => $booking->total_amount,
                'commission_rate' => $rate,
                'commission_amount' => $billableCommission,
                'is_billable' => $billableCommission > 0,
                'roi_applied' => false,
                'status' => $billableCommission > 0 ? 'billable' : ($paid > 0 ? 'waived' : 'pending'),
                'billing_month' => now()->format('Y-m'),
            ]);
        }, 3);
    }

    public function recordRefund(PaymentRefund $refund): void
    {
        DB::transaction(function () use ($refund) {
            $bookingId = PaymentRefund::query()
                ->join('payments', 'payments.id', '=', 'payment_refunds.payment_id')
                ->where('payment_refunds.id', $refund->id)
                ->value('payments.booking_id');
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $refund = PaymentRefund::query()->with('payment')->lockForUpdate()->findOrFail($refund->id);
            if ($refund->status !== 'succeeded') {
                throw new \LogicException('Only a succeeded provider refund can be posted to the ledger.');
            }
            $amount = round($refund->amount_minor / 100, 2);
            $vendorBalance = max(0, $this->accountBalance($booking->id, 'vendor_payable'));
            $revenueBalance = max(0, $this->accountBalance($booking->id, 'platform_revenue'));
            $heldBalance = $vendorBalance + $revenueBalance;
            if ($amount > $heldBalance) {
                throw new \LogicException('Refund exceeds the protected funds still held for this booking.');
            }
            $revenueDebit = $heldBalance > 0 ? round($amount * $revenueBalance / $heldBalance, 2) : 0;
            $vendorDebit = round($amount - $revenueDebit, 2);
            if ($vendorDebit > $vendorBalance) {
                $revenueDebit += $vendorDebit - $vendorBalance;
                $vendorDebit = $vendorBalance;
            }
            if ($revenueDebit > $revenueBalance) {
                $vendorDebit += $revenueDebit - $revenueBalance;
                $revenueDebit = $revenueBalance;
            }

            $entries = [['account' => 'platform_cash', 'debit' => 0, 'credit' => $amount]];
            if ($vendorDebit > 0) {
                $entries[] = ['account' => 'vendor_payable', 'vendor_id' => $booking->vendor_id, 'debit' => $vendorDebit, 'credit' => 0];
            }
            if ($revenueDebit > 0) {
                $entries[] = ['account' => 'platform_revenue', 'debit' => $revenueDebit, 'credit' => 0];
            }
            $this->post($booking, 'refund', "refund:{$refund->id}", $amount, $entries, paymentRefundId: $refund->id);
            $this->protect($booking);
        }, 3);
    }

    public function releasePayout(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless($booking->status === 'completed' && $booking->protection_status !== 'disputed', 409, 'Only an undisputed completed booking can be paid out.');
            abort_unless(
                $booking->payout_available_at && $booking->payout_available_at->isPast(),
                409,
                'The protected payout is not available until the post-event dispute window closes.'
            );
            $pendingRefund = PaymentRefund::query()
                ->whereHas('payment', fn ($query) => $query->where('booking_id', $booking->id))
                ->whereIn('status', ['pending', 'processing'])
                ->exists();
            abort_if($pendingRefund, 409, 'A payout cannot be released while a refund is pending.');
            $amount = max(0, $this->accountBalance($booking->id, 'vendor_payable'));
            if ($amount <= 0) {
                throw ValidationException::withMessages(['payout' => ['There is no vendor balance available for payout.']]);
            }
            $this->post($booking, 'payout', "payout:booking:{$booking->id}", $amount, [
                ['account' => 'vendor_payable', 'vendor_id' => $booking->vendor_id, 'debit' => $amount, 'credit' => 0],
                ['account' => 'platform_cash', 'debit' => 0, 'credit' => $amount],
            ]);
            $booking->forceFill(['vendor_payout_amount' => 0, 'protection_status' => 'released', 'payout_released_at' => now()])->saveQuietly();
        }, 3);
    }

    public function accountBalance(int $bookingId, string $account): float
    {
        $totals = FinancialLedgerEntry::query()
            ->join('financial_ledger_transactions as transactions', 'transactions.id', '=', 'financial_ledger_entries.financial_ledger_transaction_id')
            ->where('transactions.booking_id', $bookingId)->where('financial_ledger_entries.account', $account)
            ->selectRaw('COALESCE(SUM(credit), 0) AS credits, COALESCE(SUM(debit), 0) AS debits')->first();

        return round((float) $totals->credits - (float) $totals->debits, 2);
    }

    private function recordPayment(Booking $booking, Payment $payment, float $fullFee): void
    {
        if (FinancialLedgerTransaction::where('idempotency_key', "payment:{$payment->id}")->exists()) {
            return;
        }
        $alreadyEarned = max(0, $this->accountBalance($booking->id, 'platform_revenue'));
        $feePart = min((float) $payment->amount, max(0, $fullFee - $alreadyEarned));
        $vendorPart = round((float) $payment->amount - $feePart, 2);
        $entries = [['account' => 'platform_cash', 'debit' => (float) $payment->amount, 'credit' => 0]];
        if ($feePart > 0) {
            $entries[] = ['account' => 'platform_revenue', 'debit' => 0, 'credit' => $feePart];
        }
        if ($vendorPart > 0) {
            $entries[] = ['account' => 'vendor_payable', 'vendor_id' => $booking->vendor_id, 'debit' => 0, 'credit' => $vendorPart];
        }
        $this->post($booking, 'payment', "payment:{$payment->id}", (float) $payment->amount, $entries, paymentId: $payment->id);
    }

    private function post(Booking $booking, string $type, string $key, float $amount, array $entries, ?int $paymentId = null, ?int $paymentRefundId = null): FinancialLedgerTransaction
    {
        $debits = round((float) collect($entries)->sum('debit'), 2);
        $credits = round((float) collect($entries)->sum('credit'), 2);
        if ($debits !== $credits || $debits !== round($amount, 2)) {
            throw new \LogicException("Unbalanced ledger transaction {$key}: debits {$debits}, credits {$credits}.");
        }

        $transaction = FinancialLedgerTransaction::firstOrCreate(['idempotency_key' => $key], [
            'public_id' => (string) Str::uuid(), 'booking_id' => $booking->id, 'payment_id' => $paymentId,
            'payment_refund_id' => $paymentRefundId, 'type' => $type, 'amount' => $amount,
            'currency' => $booking->currency, 'description' => ucfirst($type)." for {$booking->reference}", 'occurred_at' => now(),
        ]);
        if ($transaction->wasRecentlyCreated) {
            foreach ($entries as $entry) {
                $transaction->entries()->create($entry);
            }
        }

        return $transaction;
    }
}
