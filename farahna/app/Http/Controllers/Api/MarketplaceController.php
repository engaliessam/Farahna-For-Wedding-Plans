<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PromotedListing;
use App\Models\PromotionOrder;
use App\Models\SubscriptionOrder;
use App\Models\SubscriptionPlan;
use App\Models\Vendor;
use App\Services\AuditTrail;
use App\Services\MarketplaceBillingWebhook;
use App\Services\MarketplaceCheckoutGateway;
use App\Services\PromotionBillingService;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function plans()
    {
        return response()->json(['data' => SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function subscription(Request $request)
    {
        return response()->json(['data' => $this->vendor($request)->activeSubscription()->with('plan')->first()]);
    }

    public function subscriptionOrders(Request $request)
    {
        return $this->vendor($request)->subscriptionOrders()->with(['plan', 'invoice'])->latest()->paginate(20);
    }

    public function subscribe(Request $request, SubscriptionBillingService $billing, MarketplaceCheckoutGateway $gateway)
    {
        $data = $request->validate(['plan_code' => ['required', 'string', 'exists:subscription_plans,code']]);
        $vendor = $this->vendor($request);
        $plan = SubscriptionPlan::where('code', $data['plan_code'])->where('is_active', true)->firstOrFail();
        $result = $billing->requestPlan($vendor, $plan, $this->idempotencyKey($request));

        if ($result['type'] === 'subscription') {
            $subscription = $result['subscription']->load('plan');

            return response()->json(['data' => $subscription], $subscription->wasRecentlyCreated ? 201 : 200);
        }

        $order = $result['order'];
        $checkout = $gateway->initiate($order, $request->user());

        return response()->json(['data' => $this->subscriptionOrderPayload($order->fresh(), $checkout)], 202);
    }

    public function renewSubscription(Request $request, SubscriptionBillingService $billing, MarketplaceCheckoutGateway $gateway)
    {
        $vendor = $this->vendor($request);
        $order = $billing->requestRenewal($vendor, (string) $this->idempotencyKey($request));
        $checkout = $gateway->initiate($order, $request->user());

        return response()->json(['data' => $this->subscriptionOrderPayload($order->fresh(), $checkout)], 202);
    }

    public function cancelSubscription(Request $request, SubscriptionBillingService $billing)
    {
        return response()->json(['data' => $billing->cancel($this->vendor($request))]);
    }

    public function testConfirmSubscription(Request $request, SubscriptionOrder $subscriptionOrder, SubscriptionBillingService $billing)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $vendor = $this->vendor($request);
        abort_unless($subscriptionOrder->vendor_id === $vendor->id && $subscriptionOrder->provider === 'test', 404);
        $subscription = $billing->settle(
            $subscriptionOrder,
            $subscriptionOrder->amount_minor,
            $subscriptionOrder->currency,
            'test-subscription-'.$subscriptionOrder->public_id,
            ['mode' => 'test'],
        );

        return response()->json(['data' => $subscription]);
    }

    public function promotions(Request $request)
    {
        return $this->vendor($request)->promotedListings()->with('order')->latest()->paginate(20);
    }

    public function promotionOrders(Request $request)
    {
        return $this->vendor($request)->promotionOrders()->with('promotedListing')->latest()->paginate(20);
    }

    public function promote(Request $request, PromotionBillingService $billing, MarketplaceCheckoutGateway $gateway)
    {
        $data = $request->validate([
            // Homepage inventory has no consumer yet. Do not accept payment for
            // a placement the product cannot render.
            'placement' => ['required', 'in:search,category'],
            'starts_at' => ['required', 'date', 'after_or_equal:today'],
            'days' => ['required', 'integer', 'min:1', 'max:30'],
            'funding_type' => ['sometimes', 'in:plan_credit,payment'],
        ]);
        $data['funding_type'] ??= 'plan_credit';
        $result = $billing->request($this->vendor($request), $data, (string) $this->idempotencyKey($request));
        $checkout = null;
        if ($result['order']->funding_type === 'payment' && ! in_array($result['order']->status, ['submitted', 'consumed'], true)) {
            $checkout = $gateway->initiate($result['order'], $request->user());
        }

        return response()->json(['data' => [
            'resource_type' => 'promotion_order',
            'order' => $result['order']->fresh(),
            'promotion' => $result['promotion'],
            'checkout' => $checkout,
        ]], $checkout ? 202 : 201);
    }

    public function testConfirmPromotion(Request $request, PromotionOrder $promotionOrder, PromotionBillingService $billing)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $vendor = $this->vendor($request);
        abort_unless($promotionOrder->vendor_id === $vendor->id && $promotionOrder->provider === 'test', 404);
        $promotion = $billing->settle(
            $promotionOrder,
            $promotionOrder->amount_minor,
            $promotionOrder->currency,
            'test-promotion-'.$promotionOrder->public_id,
            ['mode' => 'test'],
        );

        return response()->json(['data' => $promotion], 201);
    }

    /** Public signed provider callback; route outside the authenticated group. */
    public function billingWebhook(Request $request, MarketplaceBillingWebhook $webhook)
    {
        abort_if(strlen($request->getContent()) > 262144, 413, 'Webhook payload is too large.');
        $result = $webhook->handle(
            $request->getContent(),
            (array) $request->input('obj', []),
            (string) $request->query('hmac', ''),
        );

        return $result['status'] === 204
            ? response()->noContent()
            : response()->json(isset($result['message']) ? ['message' => $result['message']] : [], $result['status']);
    }

    public function moderationQueue(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,active,paused,completed,rejected'],
            'placement' => ['sometimes', 'in:search,category,homepage'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return PromotedListing::query()
            ->with(['vendor:id,business_name,status,published_at', 'order'])
            ->when($filters['status'] ?? 'pending', fn ($query, $status) => $query->where('status', $status))
            ->when($filters['placement'] ?? null, fn ($query, $placement) => $query->where('placement', $placement))
            ->latest()->paginate($filters['per_page'] ?? 30)->withQueryString();
    }

    public function approvePromotion(Request $request, PromotedListing $promotedListing, AuditTrail $audit, PromotionBillingService $billing)
    {
        $promotedListing = $billing->approve($promotedListing, $request->user());
        $audit->record('promotion.approved', $promotedListing, $request, [
            'promotion_order_id' => $promotedListing->promotion_order_id,
            'funding_type' => $promotedListing->order->funding_type,
            'placement' => $promotedListing->placement,
            'starts_at' => $promotedListing->starts_at,
            'ends_at' => $promotedListing->ends_at,
        ]);

        return response()->json(['data' => $promotedListing]);
    }

    public function rejectPromotion(Request $request, PromotedListing $promotedListing, AuditTrail $audit, PromotionBillingService $billing)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $promotedListing = $billing->reject($promotedListing, $request->user(), $data['reason']);
        $audit->record('promotion.rejected', $promotedListing, $request, [
            'promotion_order_id' => $promotedListing->promotion_order_id,
            'funding_type' => $promotedListing->order->funding_type,
            'reason' => $data['reason'],
        ]);

        return response()->json(['data' => $promotedListing]);
    }

    private function vendor(Request $request): Vendor
    {
        return Vendor::query()->publiclyVisible()->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        return $key !== '' ? $key : null;
    }

    private function subscriptionOrderPayload(SubscriptionOrder $order, array $checkout): array
    {
        return [
            'resource_type' => 'subscription_order',
            'order' => $order->load(['plan', 'invoice']),
            'checkout' => $checkout,
        ];
    }
}
