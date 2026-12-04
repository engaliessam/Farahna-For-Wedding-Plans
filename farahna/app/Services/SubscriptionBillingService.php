<?php

namespace App\Services;

use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionOrder;
use App\Models\SubscriptionPlan;
use App\Models\Vendor;
use App\Models\VendorSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionBillingService
{
    public function __construct(private readonly ActivityNotifier $notifications) {}

    /**
     * @return array{type:'subscription',subscription:VendorSubscription}|array{type:'order',order:SubscriptionOrder}
     */
    public function requestPlan(Vendor $vendor, SubscriptionPlan $plan, ?string $idempotencyKey): array
    {
        return DB::transaction(function () use ($vendor, $plan, $idempotencyKey) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $plan = SubscriptionPlan::query()->whereKey($plan->id)->where('is_active', true)->firstOrFail();
            $current = $vendor->activeSubscription()->lockForUpdate()->first();

            if ((float) $plan->monthly_price === 0.0) {
                return ['type' => 'subscription', 'subscription' => $this->downgradeLocked($vendor, 'free_plan_selected')];
            }

            if ($current?->subscription_plan_id === $plan->id && $current->status === 'active') {
                return ['type' => 'subscription', 'subscription' => $current];
            }

            $hasUsedTrial = DB::table('vendor_trial_entitlements')->where('vendor_id', $vendor->id)->exists();
            if (! $hasUsedTrial) {
                VendorSubscription::query()->where('vendor_id', $vendor->id)
                    ->whereIn('status', ['active', 'trialing'])
                    ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false, 'promotion_credits_remaining' => 0]);

                $subscription = VendorSubscription::create([
                    'vendor_id' => $vendor->id,
                    'subscription_plan_id' => $plan->id,
                    'status' => 'trialing',
                    'starts_at' => now(),
                    'ends_at' => now()->addDays(14),
                    'auto_renew' => false,
                    'cancel_at_period_end' => false,
                    'provider' => 'trial',
                    'promotion_credits_remaining' => $plan->promotion_credits,
                    'price_snapshot' => $plan->monthly_price,
                    'commission_rate_snapshot' => $plan->commission_rate,
                ]);
                DB::table('vendor_trial_entitlements')->insert([
                    'vendor_id' => $vendor->id,
                    'subscription_plan_id' => $plan->id,
                    'vendor_subscription_id' => $subscription->id,
                    'granted_at' => now(),
                ]);
                $this->updateAgreement($vendor, (float) $plan->commission_rate);

                return ['type' => 'subscription', 'subscription' => $subscription];
            }

            $this->assertIdempotencyKey($idempotencyKey);
            $kind = $current && $current->status === 'active' && (float) $current->price_snapshot > 0
                ? 'change'
                : 'activation';

            return ['type' => 'order', 'order' => $this->orderLocked($vendor, $plan, $kind, $idempotencyKey)];
        }, 3);
    }

    public function requestRenewal(Vendor $vendor, string $idempotencyKey): SubscriptionOrder
    {
        return DB::transaction(function () use ($vendor, $idempotencyKey) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $current = $vendor->activeSubscription()->with('plan')->lockForUpdate()->first();
            abort_unless($current && $current->status === 'active' && (float) $current->price_snapshot > 0, 409, 'There is no paid subscription to renew.');
            $this->assertIdempotencyKey($idempotencyKey);

            return $this->orderLocked($vendor, $current->plan, 'renewal', $idempotencyKey);
        }, 3);
    }

    public function settle(SubscriptionOrder $order, int $amountMinor, string $currency, string $providerTransactionId, array $payload = []): VendorSubscription
    {
        return DB::transaction(function () use ($order, $amountMinor, $currency, $providerTransactionId, $payload) {
            $order = SubscriptionOrder::query()->with('plan')->lockForUpdate()->findOrFail($order->id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($order->vendor_id);
            if ($order->status === 'settled') {
                return $order->subscription()->firstOrFail();
            }
            abort_if($order->status === 'cancelled', 409, 'A cancelled subscription order cannot activate a plan.');
            if ($amountMinor !== $order->amount_minor || strtoupper($currency) !== strtoupper($order->currency)) {
                throw ValidationException::withMessages(['payment' => ['Provider amount or currency does not match the subscription order.']]);
            }

            $periodStarts = now();
            $periodEnds = now()->addMonthNoOverflow();
            $renewing = $order->kind === 'renewal'
                ? VendorSubscription::query()->where('vendor_id', $vendor->id)
                    ->where('subscription_plan_id', $order->subscription_plan_id)
                    ->whereIn('status', ['active', 'past_due'])
                    ->latest('id')->lockForUpdate()->first()
                : null;

            if ($renewing) {
                $periodStarts = $renewing->ends_at && $renewing->ends_at->isFuture() ? $renewing->ends_at->copy() : now();
                $periodEnds = $periodStarts->copy()->addMonthNoOverflow();
                $renewing->update([
                    'status' => 'active',
                    'ends_at' => $periodEnds,
                    'cancelled_at' => null,
                    'auto_renew' => true,
                    'cancel_at_period_end' => false,
                    'last_payment_failed_at' => null,
                    'provider' => $order->provider,
                    'provider_ref' => $providerTransactionId,
                    'promotion_credits_remaining' => $order->promotion_credits_snapshot,
                    'price_snapshot' => $order->monthly_price_snapshot,
                    'commission_rate_snapshot' => $order->commission_rate_snapshot,
                ]);
                $subscription = $renewing;
            } else {
                VendorSubscription::query()->where('vendor_id', $vendor->id)
                    ->whereIn('status', ['active', 'trialing', 'past_due'])
                    ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false, 'promotion_credits_remaining' => 0]);
                $subscription = VendorSubscription::create([
                    'vendor_id' => $vendor->id,
                    'subscription_plan_id' => $order->subscription_plan_id,
                    'status' => 'active',
                    'starts_at' => $periodStarts,
                    'ends_at' => $periodEnds,
                    'auto_renew' => true,
                    'cancel_at_period_end' => false,
                    'provider' => $order->provider,
                    'provider_ref' => $providerTransactionId,
                    'promotion_credits_remaining' => $order->promotion_credits_snapshot,
                    'price_snapshot' => $order->monthly_price_snapshot,
                    'commission_rate_snapshot' => $order->commission_rate_snapshot,
                ]);
            }

            $order->update([
                'vendor_subscription_id' => $subscription->id,
                'status' => 'settled',
                'provider_transaction_id' => $providerTransactionId,
                'provider_payload' => $payload,
                'settled_at' => now(),
                'failed_at' => null,
                'failure_reason' => null,
            ]);
            $order->invoice()->lockForUpdate()->firstOrFail()->update([
                'vendor_subscription_id' => $subscription->id,
                'status' => 'paid',
                'period_starts_at' => $periodStarts,
                'period_ends_at' => $periodEnds,
                'paid_at' => now(),
                'failed_at' => null,
                'provider' => $order->provider,
                'provider_ref' => $providerTransactionId,
            ]);
            $this->updateAgreement($vendor, (float) $order->commission_rate_snapshot);
            $this->notifications->user(
                $vendor->user,
                'subscription_activated',
                'Paid plan activated',
                $order->plan_code_snapshot.' is active after verified provider settlement.',
                '/dashboard?section=billing',
                'subscription_order',
                $order->public_id,
                ['plan' => $order->plan_code_snapshot, 'invoice' => $order->invoice->number],
                dedupeKey: 'subscription:settled:'.$order->id,
            );

            return $subscription->fresh('plan');
        }, 3);
    }

    public function fail(SubscriptionOrder $order, string $reason, array $payload = []): void
    {
        DB::transaction(function () use ($order, $reason, $payload) {
            $order = SubscriptionOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($order->status, ['settled', 'cancelled'], true)) {
                return;
            }
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($order->vendor_id);
            $order->update(['status' => 'failed', 'failed_at' => now(), 'failure_reason' => $reason, 'provider_payload' => $payload]);
            $order->invoice()->lockForUpdate()->firstOrFail()->update(['status' => 'failed', 'failed_at' => now()]);
            $this->notifications->user(
                $vendor->user,
                'subscription_payment_failed',
                'Subscription payment failed',
                'Your paid plan was not activated because the provider did not settle the invoice.',
                '/dashboard?section=billing',
                'subscription_order',
                $order->public_id,
                ['plan' => $order->plan_code_snapshot],
                dedupeKey: 'subscription:failed:'.$order->id,
            );

            if ($order->kind === 'renewal') {
                VendorSubscription::query()->where('vendor_id', $vendor->id)
                    ->where('subscription_plan_id', $order->subscription_plan_id)
                    ->whereIn('status', ['active', 'past_due'])
                    ->update(['status' => 'past_due', 'last_payment_failed_at' => now(), 'auto_renew' => false]);
                $this->downgradeLocked($vendor, 'renewal_failed');
            }
        }, 3);
    }

    public function cancel(Vendor $vendor): VendorSubscription
    {
        return DB::transaction(function () use ($vendor) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            VendorSubscription::query()->where('vendor_id', $vendor->id)
                ->whereIn('status', ['active', 'trialing', 'past_due'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false, 'cancel_at_period_end' => false, 'promotion_credits_remaining' => 0]);
            SubscriptionOrder::query()->where('vendor_id', $vendor->id)->whereIn('status', ['pending', 'processing'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            SubscriptionInvoice::query()->where('vendor_id', $vendor->id)->where('status', 'open')
                ->update(['status' => 'void', 'voided_at' => now()]);

            return $this->downgradeLocked($vendor, 'vendor_cancelled');
        }, 3);
    }

    public function expireDueSubscriptions(): int
    {
        $vendorIds = VendorSubscription::query()
            ->whereIn('status', ['trialing', 'active', 'past_due'])
            ->whereNotNull('ends_at')->where('ends_at', '<=', now())
            ->distinct()->pluck('vendor_id');

        $count = 0;
        foreach ($vendorIds as $vendorId) {
            DB::transaction(function () use ($vendorId, &$count) {
                $vendor = Vendor::query()->lockForUpdate()->find($vendorId);
                if (! $vendor) {
                    return;
                }
                $expired = VendorSubscription::query()->where('vendor_id', $vendorId)
                    ->whereIn('status', ['trialing', 'active', 'past_due'])
                    ->whereNotNull('ends_at')->where('ends_at', '<=', now())
                    ->lockForUpdate()->update(['status' => 'expired', 'auto_renew' => false, 'cancel_at_period_end' => false, 'promotion_credits_remaining' => 0]);
                if ($expired > 0 && ! $vendor->activeSubscription()->exists()) {
                    $this->downgradeLocked($vendor, 'period_expired');
                    $count++;
                }
            }, 3);
        }

        return $count;
    }

    private function orderLocked(Vendor $vendor, SubscriptionPlan $plan, string $kind, string $idempotencyKey): SubscriptionOrder
    {
        $amountMinor = (int) round((float) $plan->monthly_price * 100);
        $currency = strtoupper((string) config('marketplace.currency', 'EGP'));
        $existing = SubscriptionOrder::query()->where('vendor_id', $vendor->id)
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        if ($existing) {
            if ($existing->subscription_plan_id !== $plan->id || $existing->kind !== $kind
                || $existing->amount_minor !== $amountMinor || strtoupper($existing->currency) !== $currency) {
                throw ValidationException::withMessages(['idempotency_key' => ['This key was already used for different subscription facts.']]);
            }

            return $existing;
        }

        $order = SubscriptionOrder::create([
            'public_id' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'subscription_plan_id' => $plan->id,
            'idempotency_key' => $idempotencyKey,
            'kind' => $kind,
            'status' => 'pending',
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'plan_code_snapshot' => $plan->code,
            'monthly_price_snapshot' => $plan->monthly_price,
            'commission_rate_snapshot' => $plan->commission_rate,
            'promotion_credits_snapshot' => $plan->promotion_credits,
            'media_limit_snapshot' => $plan->media_limit,
            'features_snapshot' => $plan->features,
        ]);
        $periodStarts = $kind === 'renewal'
            ? ($vendor->activeSubscription()->value('ends_at') ?? now())
            : now();
        $periodStarts = Carbon::parse($periodStarts);
        SubscriptionInvoice::create([
            'public_id' => (string) Str::uuid(),
            'number' => 'SUB-'.now()->format('Ym').'-'.strtoupper(substr(str_replace('-', '', $order->public_id), 0, 12)),
            'subscription_order_id' => $order->id,
            'vendor_id' => $vendor->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'open',
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'period_starts_at' => $periodStarts,
            'period_ends_at' => $periodStarts->copy()->addMonthNoOverflow(),
            'issued_at' => now(),
            'due_at' => now()->addDay(),
        ]);

        return $order;
    }

    private function downgradeLocked(Vendor $vendor, string $reason): VendorSubscription
    {
        $starter = SubscriptionPlan::query()->where('code', 'starter')->where('is_active', true)->firstOrFail();
        VendorSubscription::query()->where('vendor_id', $vendor->id)
            ->whereIn('status', ['active', 'trialing'])
            ->where('subscription_plan_id', '!=', $starter->id)
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false, 'promotion_credits_remaining' => 0]);
        $currentStarter = VendorSubscription::query()->where('vendor_id', $vendor->id)
            ->where('subscription_plan_id', $starter->id)->where('status', 'active')
            ->whereNull('ends_at')->latest('id')->lockForUpdate()->first();
        $subscription = $currentStarter ?: VendorSubscription::create([
            'vendor_id' => $vendor->id,
            'subscription_plan_id' => $starter->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
            'auto_renew' => false,
            'cancel_at_period_end' => false,
            'provider' => 'free',
            'provider_ref' => $reason,
            'promotion_credits_remaining' => 0,
            'price_snapshot' => 0,
            'commission_rate_snapshot' => $starter->commission_rate,
        ]);
        $this->updateAgreement($vendor, (float) $starter->commission_rate);

        return $subscription->fresh('plan');
    }

    private function updateAgreement(Vendor $vendor, float $commissionRate): void
    {
        $vendor->commissionAgreement()->updateOrCreate([], [
            'commission_rate' => $commissionRate,
            'roi_threshold' => 0,
            'roi_basis' => 'attributed_revenue',
            'roi_reached' => true,
            'roi_reached_at' => now(),
            'billing_active' => true,
            'effective_from' => now(),
        ]);
    }

    private function assertIdempotencyKey(?string $key): void
    {
        if (! $key || strlen($key) < 8 || strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['An Idempotency-Key header of 8 to 128 URL-safe characters is required for billing.'],
            ]);
        }
    }
}
