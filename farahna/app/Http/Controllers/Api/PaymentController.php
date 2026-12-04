<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingDetailResource;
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
use App\Services\VendorCalendar;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Booking payments via Paymob (deposit or full). When no gateway is configured
 * local/testing environments can run a simulated flow settled by testConfirm.
 * Production fails closed when the live gateway or webhook HMAC is incomplete.
 */
class PaymentController extends Controller
{
    /** POST /bookings/{booking}/pay — start a payment; returns a redirect URL or a test handle. */
    public function initiate(Request $request, Booking $booking, PaymentService $service)
    {
        // Reject an unrelated caller before taking the vendor scheduling lock.
        abort_unless($booking->user_id === $request->user()->id, 404);
        $type = $request->validate(['type' => ['sometimes', 'in:deposit,full']])['type'] ?? 'deposit';
        $idempotencyKey = trim((string) $request->header('Idempotency-Key', '')) ?: null;
        if ($idempotencyKey !== null && (strlen($idempotencyKey) < 8 || strlen($idempotencyKey) > 128 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $idempotencyKey))) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['The Idempotency-Key header must be 8 to 128 URL-safe characters.'],
            ]);
        }
        abort_if(! $service->configured() && ! $service->testModeAllowed(), 503, 'The payment gateway is not configured.');

        $created = false;
        $payment = DB::transaction(function () use ($request, $booking, $service, $type, $idempotencyKey, &$created) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($booking->vendor_id);
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless($booking->user_id === $request->user()->id, 403);
            abort_unless($this->vendorCanTransact($vendor), 409, 'This vendor is not currently accepting payments.');
            abort_unless($booking->status === 'pending', 409, 'This booking is not awaiting payment.');

            $hold = $booking->availability_hold_id
                ? AvailabilityHold::query()->lockForUpdate()->find($booking->availability_hold_id)
                : null;
            abort_unless($hold?->status === 'active' && $hold->expires_at->isFuture(), 409, 'The availability hold has expired.');

            $amount = $type === 'full'
                ? $booking->total_amount
                : ($booking->deposit_amount ?: round((float) $booking->total_amount * 0.20, 2));
            $amountMinor = (int) str_replace('.', '', number_format((float) $amount, 2, '.', ''));
            $currency = strtoupper($booking->currency ?? 'EGP');

            $existing = Payment::query()
                ->where('booking_id', $booking->id)
                ->when(
                    $idempotencyKey,
                    fn ($query) => $query->where('idempotency_key', $idempotencyKey),
                    fn ($query) => $query->where('status', 'pending')
                        ->where('type', $type)
                        ->where('amount_minor', $amountMinor)
                        ->where('currency', $currency)
                        ->where('created_at', '>=', now()->subHour()),
                )
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->user_id !== $request->user()->id
                    || $existing->type !== $type
                    || $existing->amount_minor !== $amountMinor
                    || strtoupper($existing->currency) !== $currency) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['This idempotency key was already used for different payment facts.'],
                    ]);
                }
                if ($existing->status !== 'pending') {
                    throw ValidationException::withMessages([
                        'payment' => ['This idempotent payment attempt is no longer pending.'],
                    ]);
                }

                return $existing;
            }

            $payment = Payment::create([
                'booking_id' => $booking->id,
                'user_id' => $request->user()->id,
                'amount' => $amount,
                'currency' => $currency,
                'amount_minor' => $amountMinor,
                'type' => $type,
                'provider' => $service->configured() ? 'paymob' : 'test',
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
            ]);
            $created = true;

            return $payment;
        }, 3);

        try {
            $res = Cache::lock('payment-initiation:'.$payment->id, 60)->block(
                10,
                fn () => $service->initiate($payment->fresh()),
            );
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'payment' => ['This payment is already being initiated. Please retry in a few seconds.'],
            ]);
        }

        $response = response()->json(['data' => array_merge([
            'payment_id' => $payment->id,
            'amount' => (float) $payment->amount,
        ], $res)]);
        if (! $created) {
            $response->headers->set('Idempotent-Replayed', 'true');
        }

        return $response;
    }

    /** POST /payments/{payment}/test-confirm — DEV/sandbox: simulate a successful gateway callback. */
    public function testConfirm(Request $request, Payment $payment, MarketplaceBilling $billing, VendorCalendar $calendar)
    {
        abort_unless($payment->booking->user_id === $request->user()->id, 403);
        abort_unless($payment->provider === 'test' && app(PaymentService::class)->testModeAllowed(), 403, 'Test confirm is disabled outside local test mode.');

        $outcome = $this->settle($payment, $billing, $calendar);

        return response()->json(['data' => [
            'payment_id' => $payment->id,
            'status' => $payment->fresh()->status,
            'settlement' => $outcome,
            'booking' => (new BookingDetailResource($payment->booking->fresh()->load(
                'vendor:id,business_name,slug,user_id',
                'user:id,name',
                'package:id,name',
            )))->resolve($request),
        ]]);
    }

    /** POST /payments/webhook/paymob — server-to-server transaction callback. */
    public function webhook(Request $request, PaymentService $service)
    {
        abort_if(strlen($request->getContent()) > 262144, 413, 'Webhook payload is too large.');
        $obj = (array) $request->input('obj', []);
        $eventId = (string) ($obj['id'] ?? hash('sha256', $request->getContent()));
        $signatureValid = $service->verifyWebhook($obj, (string) $request->query('hmac', ''));
        if (! $signatureValid) {
            // Unauthenticated input is intentionally not persisted. Otherwise an
            // attacker could turn this public callback into unbounded DB storage.
            return response()->json(['message' => 'Invalid signature'], 400);
        }
        $event = PaymentWebhookEvent::firstOrCreate(
            ['provider' => 'paymob', 'provider_event_id' => $eventId],
            ['payload_hash' => hash('sha256', $request->getContent()), 'signature_valid' => true, 'payload' => $obj],
        );
        if ($event->status === 'processed' || $event->status === 'ignored') {
            return response()->noContent();
        }
        $successful = filter_var($obj['success'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $pending = filter_var($obj['pending'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $voided = filter_var($obj['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $errored = filter_var($obj['error_occured'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        if (! $successful || $pending || $voided || $errored) {
            $event->update(['status' => 'ignored', 'processed_at' => now()]);

            return response()->noContent();
        }

        $orderId = (string) data_get($obj, 'order.id');
        $configuredIntegration = config('services.paymob.integration_id');
        if ($configuredIntegration && (int) ($obj['integration_id'] ?? 0) !== (int) $configuredIntegration) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Unexpected Paymob integration', 'processed_at' => now()]);

            return response()->json(['message' => 'Unexpected payment integration'], 409);
        }
        $payment = Payment::where('provider', 'paymob')->where('provider_ref', $orderId)->first();
        if (! $payment) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Unknown Paymob order', 'processed_at' => now()]);

            return response()->json(['message' => 'Unknown order'], 409);
        }

        $currency = strtoupper((string) ($obj['currency'] ?? ''));
        $amountMinor = (int) ($obj['amount_cents'] ?? -1);
        $isRefund = ($obj['is_refunded'] ?? false) === true;
        if ($currency !== strtoupper($payment->currency)
            || $amountMinor <= 0
            || (! $isRefund && $amountMinor !== $payment->amount_minor)
            || ($isRefund && $amountMinor > $payment->amount_minor)) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Amount or currency mismatch', 'processed_at' => now()]);

            return response()->json(['message' => 'Payment facts do not match'], 409);
        }

        if ($isRefund) {
            $result = DB::transaction(function () use ($payment, $event, $eventId, $amountMinor, $currency, $obj) {
                $vendorId = Booking::query()->whereKey($payment->booking_id)->value('vendor_id');
                Vendor::query()->lockForUpdate()->findOrFail($vendorId);
                $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);
                $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                $refund = PaymentRefund::query()->where('provider_ref', $eventId)->lockForUpdate()->first()
                    ?? PaymentRefund::query()->where('payment_id', $payment->id)
                        ->where('status', 'pending')->where('amount_minor', $amountMinor)
                        ->oldest()->lockForUpdate()->first();
                if ($refund && $refund->payment_id !== $payment->id) {
                    throw ValidationException::withMessages(['refund' => ['The provider refund reference belongs to another payment.']]);
                }
                $refund ??= PaymentRefund::create([
                    'payment_id' => $payment->id, 'provider_ref' => $eventId, 'request_key' => (string) Str::uuid(),
                    'amount_minor' => $amountMinor, 'currency' => $currency, 'status' => 'pending', 'requested_at' => now(),
                ]);

                $newlySucceeded = $refund->status !== 'succeeded';
                if ($newlySucceeded) {
                    $refund->update([
                        'provider_ref' => $eventId, 'status' => 'succeeded', 'meta' => $obj,
                        'refunded_at' => now(), 'failure_reason' => null,
                    ]);
                }

                // Always invoke the idempotent ledger repair. If a previous worker
                // committed provider state but died before posting, this replay heals it.
                app(MarketplaceBilling::class)->recordRefund($refund);
                $booking->refresh();
                if ((float) $booking->amount_refunded >= (float) $booking->amount_paid) {
                    $booking->update(['payment_status' => 'refunded', 'status' => 'refunded', 'protection_status' => 'refunded']);
                }
                if ($refund->dispute && ! $refund->dispute->refunds()->where('status', 'pending')->exists()) {
                    $refund->dispute->update(['status' => 'resolved', 'resolved_at' => now()]);
                }
                PaymentWebhookEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail()
                    ->update(['status' => 'processed', 'processed_at' => now(), 'failure_reason' => null]);

                return ['refund' => $refund->fresh(), 'booking' => $booking->fresh(), 'notify' => $newlySucceeded];
            }, 3);

            if ($result['notify']) {
                try {
                    app(ActivityNotifier::class)->bookingParties(
                        $result['booking'],
                        'refund_completed',
                        'Refund completed',
                        'The payment provider completed a refund for booking '.$result['booking']->reference.'.',
                        null,
                        ['amount' => $result['refund']->amount_minor / 100, 'currency' => $result['refund']->currency, 'status' => 'completed'],
                    );
                } catch (\Throwable $error) {
                    Log::warning('Refund notification failed after settlement commit.', [
                        'payment_refund_id' => $result['refund']->id,
                        'error' => $error->getMessage(),
                    ]);
                }
            }

            return response()->noContent();
        }

        $payment->update(['meta' => $obj, 'provider_transaction_id' => $eventId]);
        $this->settle($payment, app(MarketplaceBilling::class), app(VendorCalendar::class));
        $event->update(['status' => 'processed', 'processed_at' => now()]);

        return response()->noContent();
    }

    /** Mark the payment paid and advance the booking. */
    private function settle(Payment $payment, MarketplaceBilling $billing, VendorCalendar $calendar): string
    {
        $coordinates = Payment::query()
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->where('payments.id', $payment->id)
            ->firstOrFail(['payments.booking_id', 'bookings.vendor_id']);

        $outcome = DB::transaction(function () use ($payment, $billing, $calendar, $coordinates) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($coordinates->vendor_id);
            $booking = Booking::query()->lockForUpdate()->findOrFail($coordinates->booking_id);
            [$startsAt, $endsAt] = $calendar->normalizeInterval(
                $booking->time_slot,
                $booking->starts_at,
                $booking->ends_at,
            );
            if ($booking->starts_at !== $startsAt || $booking->ends_at !== $endsAt) {
                $booking->forceFill(['starts_at' => $startsAt, 'ends_at' => $endsAt])->saveQuietly();
            }
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') {
                return 'replayed';
            }
            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => ['Only a pending payment can be settled.']]);
            }

            $previousProtection = $booking->protection_status;
            $previousStatus = $booking->status;
            $inventoryProblem = $this->vendorCanTransact($vendor)
                ? null
                : 'The vendor was suspended or unpublished before payment settled.';
            $hold = $booking->availability_hold_id
                ? AvailabilityHold::query()->lockForUpdate()->find($booking->availability_hold_id)
                : null;

            if ($inventoryProblem === null && $booking->status === 'pending') {
                if (! $hold) {
                    $inventoryProblem = 'The booking has no availability hold.';
                } elseif ($booking->event_date->isBefore(today())) {
                    $inventoryProblem = 'The event date passed before payment settled.';
                } else {
                    $conflictingBooking = Booking::query()
                        ->where('vendor_id', $booking->vendor_id)
                        ->whereDate('event_date', $booking->event_date)
                        ->whereKeyNot($booking->id)
                        ->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
                        ->where(fn ($query) => $calendar->overlap(
                            $query,
                            $booking->time_slot,
                            $booking->starts_at,
                            $booking->ends_at,
                        ))
                        ->lockForUpdate()
                        ->first() !== null;
                    $conflictingHold = AvailabilityHold::query()->live()
                        ->where('vendor_id', $booking->vendor_id)
                        ->whereDate('event_date', $booking->event_date)
                        ->when($hold, fn ($query) => $query->whereKeyNot($hold->id))
                        ->where(fn ($query) => $calendar->overlap(
                            $query,
                            $booking->time_slot,
                            $booking->starts_at,
                            $booking->ends_at,
                        ))
                        ->lockForUpdate()
                        ->first() !== null;

                    if ($conflictingBooking || $conflictingHold
                        || $calendar->operationalConflict(
                            $booking->vendor_id,
                            $booking->event_date->toDateString(),
                            $booking->time_slot,
                            null,
                            $booking->id,
                            $hold?->id,
                            $booking->starts_at,
                            $booking->ends_at,
                        )) {
                        $inventoryProblem = 'Inventory was taken or blocked after the payment hold expired.';
                    }
                }
            } elseif ($inventoryProblem === null && in_array($booking->status, ['cancelled', 'refunded'], true)) {
                $inventoryProblem = 'Payment settled after the booking was closed.';
            } elseif ($inventoryProblem === null && ! in_array($booking->status, ['confirmed', 'deposit_paid', 'completed'], true)) {
                $inventoryProblem = 'The booking state cannot accept payment.';
            }

            $payment->update(['status' => 'paid', 'paid_at' => now()]);
            $billing->protect($booking->fresh('vendor'));
            $booking->refresh();
            $totalPaid = (float) Payment::query()->where('booking_id', $booking->id)->where('status', 'paid')->sum('amount');
            $paymentStatus = $totalPaid + 0.00001 >= (float) $booking->total_amount ? 'paid' : 'partial';

            if ($inventoryProblem !== null) {
                $changes = ['payment_status' => $paymentStatus, 'protection_status' => 'disputed'];
                if ($booking->status === 'pending') {
                    $changes += [
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancellation_reason' => mb_substr('Late payment requires reconciliation: '.$inventoryProblem, 0, 255),
                    ];
                }
                $booking->update($changes);
                if ($hold && in_array($hold->status, ['active', 'converted'], true)) {
                    $hold->update(['status' => 'released']);
                }

                return 'reconciliation_required';
            }

            $overpaid = $totalPaid > (float) $booking->total_amount + 0.00001;
            $pendingRefund = PaymentRefund::query()
                ->whereHas('payment', fn ($query) => $query->where('booking_id', $booking->id))
                ->whereIn('status', ['pending', 'processing'])
                ->exists();
            $mustRemainDisputed = $overpaid || $pendingRefund || in_array($previousProtection, ['disputed', 'released'], true);
            $booking->update([
                'payment_status' => $paymentStatus,
                'status' => $booking->status === 'completed'
                    ? 'completed'
                    : ($paymentStatus === 'paid' ? 'confirmed' : 'deposit_paid'),
                'confirmed_at' => $booking->confirmed_at ?? now(),
                'protection_status' => $mustRemainDisputed ? 'disputed' : 'protected',
            ]);
            if ($hold && $previousStatus === 'pending') {
                $hold->update(['status' => 'converted', 'converted_at' => now()]);
            }
            AvailabilitySlot::updateOrCreate(
                [
                    'vendor_id' => $booking->vendor_id,
                    'date' => $booking->event_date,
                    'time_slot' => $booking->time_slot,
                    'starts_at' => $booking->starts_at,
                    'ends_at' => $booking->ends_at,
                ],
                ['status' => 'booked'],
            );
            $booking->inquiry?->update(['status' => 'converted']);

            return $overpaid ? 'reconciliation_required' : 'settled';
        }, 3);

        if ($outcome !== 'replayed') {
            $booking = $payment->booking->fresh();
            try {
                $kind = $outcome === 'reconciliation_required' ? 'payment_reconciliation_required' : 'payment_received';
                app(ActivityNotifier::class)->bookingParties(
                    $booking,
                    $kind,
                    $outcome === 'reconciliation_required' ? 'Payment needs review' : 'Protected payment received',
                    $outcome === 'reconciliation_required'
                        ? "Payment for booking {$booking->reference} was received but needs manual reconciliation."
                        : "Payment for booking {$booking->reference} was confirmed.",
                    null,
                    ['amount' => (float) $payment->amount, 'currency' => $payment->currency, 'settlement' => $outcome],
                );
                if ($outcome === 'reconciliation_required') {
                    app(ActivityNotifier::class)->admins(
                        $kind,
                        'Payment reconciliation required',
                        "Booking {$booking->reference} received a late or conflicting payment.",
                        '/admin?section=disputes',
                        'booking',
                        $booking->id,
                    );
                }
            } catch (\Throwable $error) {
                Log::warning('Payment notification failed after settlement commit.', [
                    'payment_id' => $payment->id,
                    'error' => $error->getMessage(),
                ]);
            }
        }

        return $outcome;
    }

    private function vendorCanTransact(Vendor $vendor): bool
    {
        return $vendor->status === 'active';
    }
}
