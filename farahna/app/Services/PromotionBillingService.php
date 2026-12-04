<?php

namespace App\Services;

use App\Models\ModerationAction;
use App\Models\PromotedListing;
use App\Models\PromotionOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PromotionBillingService
{
    public function __construct(private readonly ActivityNotifier $notifications) {}

    /** @return array{order:PromotionOrder,promotion:?PromotedListing} */
    public function request(Vendor $vendor, array $data, string $idempotencyKey): array
    {
        $this->assertIdempotencyKey($idempotencyKey);

        return DB::transaction(function () use ($vendor, $data, $idempotencyKey) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $startsAt = Carbon::parse($data['starts_at'])->startOfDay();
            $endsAt = $startsAt->copy()->addDays((int) $data['days']);
            $fundingType = $data['funding_type'];
            $amountMinor = $fundingType === 'payment'
                ? (int) round((float) config('marketplace.promotion_daily_price', 150) * (int) $data['days'] * 100)
                : 0;
            $currency = strtoupper((string) config('marketplace.currency', 'EGP'));

            $existing = PromotionOrder::query()->where('vendor_id', $vendor->id)
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->funding_type !== $fundingType || $existing->placement !== $data['placement']
                    || ! $existing->starts_at->equalTo($startsAt) || $existing->days !== (int) $data['days']
                    || $existing->amount_minor !== $amountMinor || strtoupper($existing->currency) !== $currency) {
                    throw ValidationException::withMessages(['idempotency_key' => ['This key was already used for different promotion facts.']]);
                }

                return ['order' => $existing, 'promotion' => $existing->promotedListing];
            }

            $subscription = null;
            if ($fundingType === 'plan_credit') {
                $subscription = $vendor->activeSubscription()->lockForUpdate()->first();
                abort_unless($subscription && $subscription->promotion_credits_remaining > 0, 409, 'No promotion credit is available. Choose paid checkout instead.');
                $subscription->decrement('promotion_credits_remaining');
            }

            $order = PromotionOrder::create([
                'public_id' => (string) Str::uuid(),
                'vendor_id' => $vendor->id,
                'vendor_subscription_id' => $subscription?->id,
                'idempotency_key' => $idempotencyKey,
                'funding_type' => $fundingType,
                'status' => $fundingType === 'plan_credit' ? 'reserved' : 'pending_payment',
                'placement' => $data['placement'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'days' => (int) $data['days'],
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'provider' => $fundingType === 'plan_credit' ? 'plan_credit' : 'pending',
            ]);

            $promotion = null;
            if ($fundingType === 'plan_credit') {
                $promotion = $this->submitLocked($order);
            }

            return ['order' => $order->fresh(), 'promotion' => $promotion];
        }, 3);
    }

    public function settle(PromotionOrder $order, int $amountMinor, string $currency, string $providerTransactionId, array $payload = []): PromotedListing
    {
        return DB::transaction(function () use ($order, $amountMinor, $currency, $providerTransactionId, $payload) {
            $order = PromotionOrder::query()->lockForUpdate()->findOrFail($order->id);
            Vendor::query()->lockForUpdate()->findOrFail($order->vendor_id);
            abort_unless($order->funding_type === 'payment', 409, 'Only a paid promotion order can be provider-settled.');
            if (in_array($order->status, ['submitted', 'consumed'], true)) {
                return $order->promotedListing()->firstOrFail();
            }
            abort_if(in_array($order->status, ['cancelled', 'released', 'refund_pending'], true), 409, 'This promotion order can no longer be settled.');
            if ($amountMinor !== $order->amount_minor || strtoupper($currency) !== strtoupper($order->currency)) {
                throw ValidationException::withMessages(['payment' => ['Provider amount or currency does not match the promotion order.']]);
            }

            $order->update([
                'status' => 'settled',
                'provider_transaction_id' => $providerTransactionId,
                'provider_payload' => $payload,
                'paid_at' => now(),
                'failed_at' => null,
                'failure_reason' => null,
            ]);

            $promotion = $this->submitLocked($order);
            $this->notifications->user(
                $order->vendor->user,
                'promotion_payment_settled',
                'Promotion submitted for moderation',
                'Provider settlement was verified. The sponsored placement is now awaiting moderation.',
                '/dashboard?section=billing',
                'promotion_order',
                $order->public_id,
                ['placement' => $order->placement],
                dedupeKey: 'promotion:settled:'.$order->id,
            );

            return $promotion;
        }, 3);
    }

    public function fail(PromotionOrder $order, string $reason, array $payload = []): void
    {
        DB::transaction(function () use ($order, $reason, $payload) {
            $order = PromotionOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($order->status, ['submitted', 'consumed', 'released', 'cancelled'], true)) {
                return;
            }
            $order->update([
                'status' => 'failed',
                'failed_at' => now(),
                'failure_reason' => $reason,
                'provider_payload' => $payload,
            ]);
        }, 3);
    }

    public function approve(PromotedListing $promotedListing, User $moderator): PromotedListing
    {
        return DB::transaction(function () use ($promotedListing, $moderator) {
            $promotion = PromotedListing::query()->with('order')->lockForUpdate()->findOrFail($promotedListing->id);
            abort_unless($promotion->status === 'pending', 409, 'Only pending promotions can be approved.');
            $order = $promotion->order
                ? PromotionOrder::query()->lockForUpdate()->findOrFail($promotion->promotion_order_id)
                : null;
            abort_unless($order && $order->status === 'submitted' && $order->vendor_id === $promotion->vendor_id, 409, 'The promotion has no durable funded order.');
            abort_unless(
                $order->placement === $promotion->placement
                && $order->starts_at->equalTo($promotion->starts_at)
                && $order->ends_at->equalTo($promotion->ends_at),
                409,
                'The moderation request does not match its funded order.',
            );
            $creditSettled = $order->funding_type === 'plan_credit'
                && $order->vendor_subscription_id !== null
                && $order->amount_minor === 0
                && $promotion->used_plan_credit;
            $paymentSettled = $order->funding_type === 'payment'
                && $order->amount_minor > 0
                && $order->paid_at !== null
                && $order->provider_transaction_id !== null
                && ! $promotion->used_plan_credit;
            abort_unless($creditSettled || $paymentSettled, 409, 'The promotion order is neither settled nor backed by a reserved plan credit.');
            Vendor::query()->publiclyVisible()->whereKey($promotion->vendor_id)->firstOrFail();
            abort_unless($promotion->ends_at->isFuture(), 409, 'This promotion has already expired.');

            $promotion->update(['status' => 'active', 'approved_by' => $moderator->id, 'approved_at' => now()]);
            $order->update(['status' => 'consumed', 'consumed_at' => now()]);
            ModerationAction::create([
                'moderator_id' => $moderator->id,
                'subject_type' => $promotion->getMorphClass(),
                'subject_id' => $promotion->id,
                'action' => 'approve',
                'from_status' => 'pending',
                'to_status' => 'active',
                'reason' => $creditSettled
                    ? 'Promotion approved with a durable reserved plan credit.'
                    : 'Promotion approved after provider-settled payment.',
            ]);
            $this->notifications->user(
                $promotion->vendor->user,
                'promotion_approved',
                'Promotion approved',
                'Your Sponsored placement passed moderation.',
                '/dashboard?section=billing',
                'promotion_order',
                $order->public_id,
                ['placement' => $promotion->placement],
                dedupeKey: 'promotion:approved:'.$order->id,
            );

            return $promotion->fresh('order');
        }, 3);
    }

    public function reject(PromotedListing $promotedListing, User $moderator, string $reason): PromotedListing
    {
        return DB::transaction(function () use ($promotedListing, $moderator, $reason) {
            $promotion = PromotedListing::query()->with('order')->lockForUpdate()->findOrFail($promotedListing->id);
            abort_unless($promotion->status === 'pending', 409, 'Only a pending promotion can be rejected.');
            $order = $promotion->order
                ? PromotionOrder::query()->lockForUpdate()->findOrFail($promotion->promotion_order_id)
                : null;
            abort_unless($order && $order->status === 'submitted', 409, 'The promotion has no reversible funded order.');

            if ($order->funding_type === 'plan_credit') {
                abort_unless($order->vendor_subscription_id, 409, 'The reserved credit has no source subscription.');
                VendorSubscription::query()->whereKey($order->vendor_subscription_id)
                    ->lockForUpdate()->firstOrFail()->increment('promotion_credits_remaining');
                $order->update(['status' => 'released', 'released_at' => now()]);
            } else {
                // Provider refunds must be reconciled independently; never mark a
                // rejected paid order as refunded before the signed provider event.
                $order->update(['status' => 'refund_pending']);
            }
            $promotion->update(['status' => 'rejected']);
            ModerationAction::create([
                'moderator_id' => $moderator->id,
                'subject_type' => $promotion->getMorphClass(),
                'subject_id' => $promotion->id,
                'action' => 'reject',
                'from_status' => 'pending',
                'to_status' => 'rejected',
                'reason' => $reason,
            ]);
            $this->notifications->user(
                $promotion->vendor->user,
                'promotion_rejected',
                'Promotion not approved',
                $order->funding_type === 'plan_credit'
                    ? 'The reserved plan credit was restored.'
                    : 'The paid order is awaiting provider refund reconciliation.',
                '/dashboard?section=billing',
                'promotion_order',
                $order->public_id,
                ['reason' => $reason],
                dedupeKey: 'promotion:rejected:'.$order->id,
            );

            return $promotion->fresh('order');
        }, 3);
    }

    private function submitLocked(PromotionOrder $order): PromotedListing
    {
        $promotion = PromotedListing::query()->where('promotion_order_id', $order->id)->lockForUpdate()->first();
        if (! $promotion) {
            $promotion = PromotedListing::create([
                'vendor_id' => $order->vendor_id,
                'vendor_subscription_id' => $order->vendor_subscription_id,
                'promotion_order_id' => $order->id,
                'placement' => $order->placement,
                'starts_at' => $order->starts_at,
                'ends_at' => $order->ends_at,
                'total_price' => $order->amount_minor / 100,
                'used_plan_credit' => $order->funding_type === 'plan_credit',
                'status' => 'pending',
                'label' => 'Sponsored',
            ]);
        }
        $order->update(['status' => 'submitted', 'submitted_at' => $order->submitted_at ?: now()]);

        return $promotion;
    }

    private function assertIdempotencyKey(string $key): void
    {
        if (strlen($key) < 8 || strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['An Idempotency-Key header of 8 to 128 URL-safe characters is required for promotions.'],
            ]);
        }
    }
}
