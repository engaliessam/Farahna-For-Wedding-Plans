<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\PromotedListing;
use App\Models\PromotionOrder;
use App\Models\SubscriptionOrder;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorSubscription;
use App\Services\MarketplaceBillingWebhook;
use App\Services\PromotionBillingService;
use App\Services\SubscriptionBillingService;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceBillingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_one_vendor_wide_trial_expires_atomically_to_starter_and_another_plan_requires_checkout(): void
    {
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();

        $this->actingAs($owner)->postJson('/api/v1/vendor/billing/subscription', ['plan_code' => 'growth'])
            ->assertCreated()->assertJsonPath('data.status', 'trialing');
        $trial = $vendor->activeSubscription()->firstOrFail();
        $trial->update(['ends_at' => now()->subSecond()]);

        $this->assertSame(1, app(SubscriptionBillingService::class)->expireDueSubscriptions());
        $this->assertSame('expired', $trial->fresh()->status);
        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->assertSame(10.0, (float) $vendor->fresh()->commissionAgreement->commission_rate);
        $this->assertDatabaseCount('vendor_trial_entitlements', 1);

        $response = $this->actingAs($owner)->postJson(
            '/api/v1/vendor/billing/subscription',
            ['plan_code' => 'pro'],
            ['Idempotency-Key' => 'subscription-pro-after-trial-001'],
        )->assertStatus(202)
            ->assertJsonPath('data.resource_type', 'subscription_order')
            ->assertJsonPath('data.order.status', 'processing')
            ->assertJsonPath('data.order.plan.code', 'pro')
            ->assertJsonPath('data.checkout.mode', 'test');

        $publicId = $response->json('data.order.public_id');
        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->actingAs($owner)->postJson(
            '/api/v1/vendor/billing/subscription',
            ['plan_code' => 'pro'],
            ['Idempotency-Key' => 'subscription-pro-after-trial-001'],
        )->assertStatus(202)->assertJsonPath('data.order.public_id', $publicId);
        $this->assertSame(1, SubscriptionOrder::where('vendor_id', $vendor->id)->where('plan_code_snapshot', 'pro')->count());
    }

    public function test_paid_subscription_activates_only_after_idempotent_server_settlement_and_cancel_restores_starter(): void
    {
        [$owner, $vendor] = $this->expiredTrialVendor();
        $response = $this->actingAs($owner)->postJson(
            '/api/v1/vendor/billing/subscription',
            ['plan_code' => 'pro'],
            ['Idempotency-Key' => 'activate-pro-provider-order-001'],
        )->assertStatus(202);
        $order = SubscriptionOrder::where('public_id', $response->json('data.order.public_id'))->firstOrFail();

        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $notificationsBefore = OutboxMessage::where('type', 'notification.database')->count();
        $first = app(SubscriptionBillingService::class)->settle(
            $order,
            $order->amount_minor,
            $order->currency,
            'provider-transaction-sub-001',
            ['signed' => true],
        );
        $second = app(SubscriptionBillingService::class)->settle(
            $order,
            $order->amount_minor,
            $order->currency,
            'provider-transaction-sub-001',
            ['signed' => true],
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame('pro', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->assertSame(1, VendorSubscription::where('vendor_id', $vendor->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('subscription_orders', ['id' => $order->id, 'status' => 'settled']);
        $this->assertDatabaseHas('subscription_invoices', ['subscription_order_id' => $order->id, 'status' => 'paid']);
        $this->assertSame(5.0, (float) $vendor->fresh()->commissionAgreement->commission_rate);
        $this->assertSame($notificationsBefore + 1, OutboxMessage::where('type', 'notification.database')->count());

        app(SubscriptionBillingService::class)->cancel($vendor);
        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->assertSame(10.0, (float) $vendor->fresh()->commissionAgreement->commission_rate);
    }

    public function test_signed_webhook_rejects_forgery_and_fact_mismatch_then_reconciles_once(): void
    {
        [$owner, $vendor] = $this->expiredTrialVendor();
        $response = $this->actingAs($owner)->postJson(
            '/api/v1/vendor/billing/subscription',
            ['plan_code' => 'growth'],
            ['Idempotency-Key' => 'webhook-growth-order-001'],
        )->assertStatus(202);
        $order = SubscriptionOrder::where('public_id', $response->json('data.order.public_id'))->firstOrFail();
        $order->update(['provider' => 'paymob', 'provider_ref' => 'paymob-marketplace-order-1001']);
        config()->set('services.paymob.hmac', 'marketplace-webhook-secret');
        config()->set('services.paymob.integration_id', 77123);

        $valid = $this->paymobObject($order, 'paymob-transaction-good');
        $this->assertSame(400, app(MarketplaceBillingWebhook::class)
            ->handle(json_encode(['obj' => $valid]), $valid, 'forged')['status']);
        $this->assertDatabaseCount('billing_webhook_events', 0);

        $mismatch = $this->paymobObject($order, 'paymob-transaction-mismatch');
        $mismatch['amount_cents']++;
        $this->assertSame(409, app(MarketplaceBillingWebhook::class)->handle(
            json_encode(['obj' => $mismatch]),
            $mismatch,
            $this->paymobHmac($mismatch),
        )['status']);
        $this->assertNotSame('settled', $order->fresh()->status);
        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);

        $raw = json_encode(['obj' => $valid]);
        $signature = $this->paymobHmac($valid);
        $this->assertSame(204, app(MarketplaceBillingWebhook::class)->handle($raw, $valid, $signature)['status']);
        $this->assertSame(204, app(MarketplaceBillingWebhook::class)->handle($raw, $valid, $signature)['status']);
        $this->assertSame('growth', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->assertSame(1, VendorSubscription::where('vendor_id', $vendor->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('billing_webhook_events', [
            'provider_event_id' => 'paymob-transaction-good',
            'event_type' => 'settled',
            'status' => 'processed',
        ]);
    }

    public function test_failed_renewal_records_failure_and_downgrades_without_leaking_paid_entitlements(): void
    {
        [$owner, $vendor] = $this->expiredTrialVendor();
        $plan = SubscriptionPlan::where('code', 'growth')->firstOrFail();
        $activation = app(SubscriptionBillingService::class)->requestPlan($vendor, $plan, 'activate-growth-direct-001')['order'];
        app(SubscriptionBillingService::class)->settle($activation, $activation->amount_minor, $activation->currency, 'activation-settlement-001');

        $renewal = app(SubscriptionBillingService::class)->requestRenewal($vendor, 'renew-growth-failure-001');
        app(SubscriptionBillingService::class)->fail($renewal, 'Provider declined renewal.');

        $this->assertDatabaseHas('subscription_orders', ['id' => $renewal->id, 'kind' => 'renewal', 'status' => 'failed']);
        $this->assertDatabaseHas('subscription_invoices', ['subscription_order_id' => $renewal->id, 'status' => 'failed']);
        $this->assertDatabaseHas('vendor_subscriptions', ['vendor_id' => $vendor->id, 'subscription_plan_id' => $plan->id, 'status' => 'past_due']);
        $this->assertSame('starter', $vendor->activeSubscription()->with('plan')->firstOrFail()->plan->code);
        $this->assertSame(10.0, (float) $vendor->fresh()->commissionAgreement->commission_rate);
    }

    public function test_credit_reservation_is_idempotent_consumed_on_approval_and_restored_once_on_rejection(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $growthOwner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $growthVendor = Vendor::where('user_id', $growthOwner->id)->firstOrFail();
        $growthSubscription = $growthVendor->activeSubscription()->firstOrFail();
        $payload = ['placement' => 'search', 'starts_at' => today()->toDateString(), 'days' => 5, 'funding_type' => 'plan_credit'];

        $response = $this->actingAs($growthOwner)->postJson('/api/v1/vendor/promotions', $payload, [
            'Idempotency-Key' => 'promotion-credit-reject-001',
        ])->assertCreated()->assertJsonPath('data.order.status', 'submitted');
        $promotionId = $response->json('data.promotion.id');
        $orderPublicId = $response->json('data.order.public_id');
        $this->assertSame(0, $growthSubscription->fresh()->promotion_credits_remaining);

        $this->actingAs($growthOwner)->postJson('/api/v1/vendor/promotions', $payload, [
            'Idempotency-Key' => 'promotion-credit-reject-001',
        ])->assertCreated()->assertJsonPath('data.order.public_id', $orderPublicId);
        $this->assertSame(0, $growthSubscription->fresh()->promotion_credits_remaining);
        $this->actingAs($admin)->patchJson('/api/v1/admin/promotions/'.$promotionId.'/reject', [
            'reason' => 'The placement creative needs a documented correction.',
        ])->assertOk()->assertJsonPath('data.order.status', 'released');
        $this->assertSame(1, $growthSubscription->fresh()->promotion_credits_remaining);
        $this->actingAs($admin)->patchJson('/api/v1/admin/promotions/'.$promotionId.'/reject', [
            'reason' => 'A replay must never restore the same credit twice.',
        ])->assertConflict();
        $this->assertSame(1, $growthSubscription->fresh()->promotion_credits_remaining);

        $proOwner = User::where('email', 'makeup@farahna.test')->firstOrFail();
        $approval = $this->actingAs($proOwner)->postJson('/api/v1/vendor/promotions', $payload, [
            'Idempotency-Key' => 'promotion-credit-approve-001',
        ])->assertCreated();
        $this->actingAs($admin)->patchJson('/api/v1/admin/promotions/'.$approval->json('data.promotion.id').'/approve')
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.order.status', 'consumed');
    }

    public function test_paid_promotion_is_not_created_before_settlement_and_unfunded_rows_cannot_be_approved(): void
    {
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $payload = ['placement' => 'category', 'starts_at' => today()->toDateString(), 'days' => 3, 'funding_type' => 'payment'];

        $response = $this->actingAs($owner)->postJson('/api/v1/vendor/promotions', $payload, [
            'Idempotency-Key' => 'promotion-paid-provider-001',
        ])->assertStatus(202)
            ->assertJsonPath('data.promotion', null)
            ->assertJsonPath('data.checkout.mode', 'test');
        $order = PromotionOrder::where('public_id', $response->json('data.order.public_id'))->firstOrFail();
        $this->assertSame(0, PromotedListing::where('promotion_order_id', $order->id)->count());

        $promotion = app(PromotionBillingService::class)->settle(
            $order,
            $order->amount_minor,
            $order->currency,
            'provider-promotion-transaction-001',
            ['signed' => true],
        );
        $same = app(PromotionBillingService::class)->settle(
            $order,
            $order->amount_minor,
            $order->currency,
            'provider-promotion-transaction-001',
            ['signed' => true],
        );
        $this->assertSame($promotion->id, $same->id);
        $this->assertSame(1, PromotedListing::where('promotion_order_id', $order->id)->count());
        $this->actingAs($admin)->patchJson('/api/v1/admin/promotions/'.$promotion->id.'/approve')
            ->assertOk()->assertJsonPath('data.order.status', 'consumed');

        $unfunded = PromotedListing::create([
            'vendor_id' => $vendor->id,
            'placement' => 'search',
            'starts_at' => now(),
            'ends_at' => now()->addDays(2),
            'total_price' => 300,
            'used_plan_credit' => false,
            'status' => 'pending',
        ]);
        $this->actingAs($admin)->patchJson('/api/v1/admin/promotions/'.$unfunded->id.'/approve')->assertConflict();
    }

    /** @return array{0:User,1:Vendor} */
    private function expiredTrialVendor(): array
    {
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();
        $growth = SubscriptionPlan::where('code', 'growth')->firstOrFail();
        $trial = app(SubscriptionBillingService::class)->requestPlan($vendor, $growth, null)['subscription'];
        $trial->update(['ends_at' => now()->subSecond()]);
        app(SubscriptionBillingService::class)->expireDueSubscriptions();

        return [$owner, $vendor->fresh()];
    }

    private function paymobObject(SubscriptionOrder $order, string $transactionId): array
    {
        return [
            'amount_cents' => $order->amount_minor,
            'created_at' => now()->toIso8601String(),
            'currency' => $order->currency,
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => $transactionId,
            'integration_id' => 77123,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 'paymob-marketplace-order-1001'],
            'owner' => 11,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ];
    }

    private function paymobHmac(array $object): string
    {
        $keys = [
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
            'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
            'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ];
        $value = '';
        foreach ($keys as $key) {
            $part = data_get($object, $key);
            $value .= is_bool($part) ? ($part ? 'true' : 'false') : (string) $part;
        }

        return hash_hmac('sha512', $value, 'marketplace-webhook-secret');
    }
}
