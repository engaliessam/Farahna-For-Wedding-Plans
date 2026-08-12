<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityHold;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookEvent;
use App\Models\Vendor;
use App\Services\ActivityNotifier;
use App\Services\MarketplaceBilling;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Booking payments via Paymob (deposit or full). When no gateway is configured
 * the flow runs in "test mode" and is settled by testConfirm — so the
 * end-to-end booking → pay → confirmed path works without live keys.
 */
class PaymentController extends Controller
{
    /** POST /bookings/{booking}/pay — start a payment; returns a redirect URL or a test handle. */
    public function initiate(Request $request, Booking $booking, PaymentService $service)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        abort_unless($booking->status === 'pending', 409, 'This booking is not awaiting payment.');
        abort_unless($booking->availabilityHold?->status === 'active' && $booking->availabilityHold->expires_at->isFuture(), 409, 'The availability hold has expired.');
        $type = $request->validate(['type' => ['sometimes', 'in:deposit,full']])['type'] ?? 'deposit';

        $amount = $type === 'full' ? $booking->total_amount : ($booking->deposit_amount ?: round((float) $booking->total_amount * 0.20, 2));
        $amountMinor = (int) str_replace('.', '', number_format((float) $amount, 2, '.', ''));

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $request->user()->id,
            'amount' => $amount,
            'currency' => $booking->currency ?? 'EGP',
            'amount_minor' => $amountMinor,
            'type' => $type,
            'provider' => $service->configured() ? 'paymob' : 'test',
            'status' => 'pending',
        ]);

        $res = $service->initiate($payment);

        return response()->json(['data' => array_merge(['payment_id' => $payment->id, 'amount' => $amount], $res)]);
    }

    /** POST /payments/{payment}/test-confirm — DEV/sandbox: simulate a successful gateway callback. */
    public function testConfirm(Request $request, Payment $payment)
    {
        abort_unless($payment->booking->user_id === $request->user()->id, 403);
        abort_unless($payment->provider === 'test' || app()->isLocal(), 403, 'Test confirm is disabled in production.');

        $this->settle($payment, app(MarketplaceBilling::class));

        return response()->json(['data' => ['payment_id' => $payment->id, 'status' => 'paid', 'booking' => $payment->booking->fresh()]]);
    }

    /** POST /payments/webhook/paymob — server-to-server transaction callback. */
    public function webhook(Request $request, PaymentService $service)
    {
        $obj = (array) $request->input('obj', []);
        $eventId = (string) ($obj['id'] ?? hash('sha256', $request->getContent()));
        $signatureValid = $service->verifyWebhook($obj, (string) $request->query('hmac', ''));
        $event = PaymentWebhookEvent::firstOrCreate(
            ['provider' => 'paymob', 'provider_event_id' => $eventId],
            ['payload_hash' => hash('sha256', $request->getContent()), 'signature_valid' => $signatureValid, 'payload' => $obj],
        );
        if ($event->status === 'processed' || $event->status === 'ignored') {
            return response()->noContent();
        }
        if (! $signatureValid) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Invalid signature', 'processed_at' => now()]);

            return response()->json(['message' => 'Invalid signature'], 400);
        }
        if (! ($obj['success'] ?? false)) {
            $event->update(['status' => 'ignored', 'processed_at' => now()]);

            return response()->noContent();
        }

        $orderId = (string) data_get($obj, 'order.id');
        $payment = Payment::where('provider', 'paymob')->where('provider_ref', $orderId)->first();
        if (! $payment) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Unknown Paymob order', 'processed_at' => now()]);

            return response()->json(['message' => 'Unknown order'], 409);
        }

        $currency = strtoupper((string) ($obj['currency'] ?? ''));
        $amountMinor = (int) ($obj['amount_cents'] ?? -1);
        if ($currency !== strtoupper($payment->currency) || $amountMinor !== $payment->amount_minor) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Amount or currency mismatch', 'processed_at' => now()]);

            return response()->json(['message' => 'Payment facts do not match'], 409);
        }

        if (($obj['is_refunded'] ?? false) === true) {
            $refund = PaymentRefund::where('provider_ref', $eventId)->first()
                ?? PaymentRefund::where('payment_id', $payment->id)->where('status', 'pending')->where('amount_minor', $amountMinor)->oldest()->first();
            $refund ??= PaymentRefund::create([
                'payment_id' => $payment->id, 'provider_ref' => $eventId, 'request_key' => (string) Str::uuid(),
                'amount_minor' => $amountMinor, 'currency' => $currency, 'status' => 'pending', 'requested_at' => now(),
            ]);
            if ($refund->status !== 'succeeded') {
                $refund->update(['provider_ref' => $eventId, 'status' => 'succeeded', 'meta' => $obj, 'refunded_at' => now(), 'failure_reason' => null]);
                app(MarketplaceBilling::class)->recordRefund($refund);
                app(ActivityNotifier::class)->bookingParties(
                    $payment->booking->fresh(),
                    'refund_completed',
                    'Refund completed',
                    'The payment provider completed a refund for booking '.$payment->booking->reference.'.',
                    null,
                    ['amount' => $refund->amount_minor / 100, 'currency' => $refund->currency, 'status' => 'completed'],
                );
            }
            $booking = $payment->booking->fresh();
            if ((float) $booking->amount_refunded >= (float) $booking->amount_paid) {
                $booking->update(['payment_status' => 'refunded', 'status' => 'refunded', 'protection_status' => 'refunded']);
            }
            if ($refund->dispute && ! $refund->dispute->refunds()->where('status', 'pending')->exists()) {
                $refund->dispute->update(['status' => 'resolved', 'resolved_at' => now()]);
            }
            $event->update(['status' => 'processed', 'processed_at' => now()]);

            return response()->noContent();
        }

        $payment->update(['meta' => $obj, 'provider_transaction_id' => $eventId]);
        $this->settle($payment, app(MarketplaceBilling::class));
        $event->update(['status' => 'processed', 'processed_at' => now()]);

        return response()->noContent();
    }

    /** Mark the payment paid and advance the booking. */
    private function settle(Payment $payment, MarketplaceBilling $billing): void
    {
        $settled = DB::transaction(function () use ($payment, $billing) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') {
                return false;
            }
            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);
            Vendor::query()->lockForUpdate()->findOrFail($booking->vendor_id);
            $hold = AvailabilityHold::query()->lockForUpdate()->findOrFail($booking->availability_hold_id);

            $conflict = AvailabilityHold::query()->live()->where('vendor_id', $booking->vendor_id)
                ->whereDate('event_date', $booking->event_date)->whereKeyNot($hold->id)
                ->where(fn ($q) => $q->where('time_slot', $booking->time_slot)->orWhere('time_slot', 'full_day')
                    ->when($booking->time_slot === 'full_day', fn ($q) => $q->orWhereIn('time_slot', ['daytime', 'evening'])))
                ->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['payment' => ['Payment requires manual reconciliation because inventory was taken after hold expiry.']]);
            }

            $payment->update(['status' => 'paid', 'paid_at' => now()]);
            $booking->update([
                'payment_status' => $payment->type === 'full' ? 'paid' : 'partial',
                'status' => $payment->type === 'full' ? 'confirmed' : 'deposit_paid',
                'confirmed_at' => $booking->confirmed_at ?? now(),
            ]);
            $billing->protect($booking->fresh('vendor'));
            $hold->update(['status' => 'converted', 'converted_at' => now()]);
            AvailabilityHold::query()->live()->where('vendor_id', $booking->vendor_id)
                ->whereDate('event_date', $booking->event_date)->whereKeyNot($hold->id)
                ->where(fn ($q) => $q->where('time_slot', $booking->time_slot)->orWhere('time_slot', 'full_day')
                    ->when($booking->time_slot === 'full_day', fn ($q) => $q->orWhereIn('time_slot', ['daytime', 'evening'])))
                ->update(['status' => 'released']);
            AvailabilitySlot::updateOrCreate(
                ['vendor_id' => $booking->vendor_id, 'date' => $booking->event_date, 'time_slot' => $booking->time_slot],
                ['status' => 'booked'],
            );
            $booking->inquiry?->update(['status' => 'converted']);

            return true;
        }, 3);
        if ($settled) {
            $booking = $payment->booking->fresh();
            app(ActivityNotifier::class)->bookingParties(
                $booking,
                'payment_received',
                'Protected payment received',
                "Payment for booking {$booking->reference} was confirmed.",
                null,
                ['amount' => (float) $payment->amount, 'currency' => $payment->currency],
            );
        }
    }
}
