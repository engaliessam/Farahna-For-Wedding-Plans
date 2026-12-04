<?php

namespace App\Services;

use App\Models\BillingWebhookEvent;
use App\Models\PromotionOrder;
use App\Models\SubscriptionOrder;

class MarketplaceBillingWebhook
{
    public function __construct(
        private readonly MarketplaceCheckoutGateway $gateway,
        private readonly SubscriptionBillingService $subscriptions,
        private readonly PromotionBillingService $promotions,
    ) {}

    /** @return array{status:int,message?:string} */
    public function handle(string $rawPayload, array $object, string $hmac): array
    {
        if (! $this->gateway->verifyWebhook($object, $hmac)) {
            return ['status' => 400, 'message' => 'Invalid signature'];
        }

        $eventId = (string) ($object['id'] ?? hash('sha256', $rawPayload));
        $event = BillingWebhookEvent::firstOrCreate(
            ['provider' => 'paymob', 'provider_event_id' => $eventId],
            [
                'payload_hash' => hash('sha256', $rawPayload),
                'signature_valid' => true,
                'payload' => $object,
                'status' => 'received',
            ],
        );
        $successful = filter_var($object['success'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        if ($event->status === 'processed' && ($event->event_type === 'settled' || ! $successful)) {
            return ['status' => 204];
        }
        $event->update([
            'payload_hash' => hash('sha256', $rawPayload),
            'payload' => $object,
            'signature_valid' => true,
        ]);

        $configuredIntegration = config('services.paymob.integration_id');
        if ($configuredIntegration && (int) ($object['integration_id'] ?? 0) !== (int) $configuredIntegration) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Unexpected Paymob integration', 'processed_at' => now()]);

            return ['status' => 409, 'message' => 'Unexpected payment integration'];
        }

        $providerRef = (string) data_get($object, 'order.id');
        $subscriptionOrder = SubscriptionOrder::query()->where('provider', 'paymob')->where('provider_ref', $providerRef)->first();
        $promotionOrder = PromotionOrder::query()->where('provider', 'paymob')->where('provider_ref', $providerRef)->first();
        if (($subscriptionOrder ? 1 : 0) + ($promotionOrder ? 1 : 0) !== 1) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Unknown or ambiguous marketplace order', 'processed_at' => now()]);

            return ['status' => 409, 'message' => 'Unknown marketplace order'];
        }
        $order = $subscriptionOrder ?: $promotionOrder;
        $orderType = $subscriptionOrder ? 'subscription' : 'promotion';
        $event->update(['order_type' => $orderType, 'order_id' => $order->id]);

        $amountMinor = (int) ($object['amount_cents'] ?? -1);
        $currency = strtoupper((string) ($object['currency'] ?? ''));
        if ($amountMinor !== $order->amount_minor || $currency !== strtoupper($order->currency)) {
            $event->update(['status' => 'failed', 'failure_reason' => 'Amount or currency mismatch', 'processed_at' => now()]);

            return ['status' => 409, 'message' => 'Payment facts do not match'];
        }

        $pending = filter_var($object['pending'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $voided = filter_var($object['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $errored = filter_var($object['error_occured'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        if ($pending) {
            $event->update(['event_type' => 'pending', 'status' => 'received', 'processed_at' => null]);

            return ['status' => 202];
        }
        if (! $successful || $voided || $errored) {
            $reason = $voided ? 'Provider voided payment' : ($errored ? 'Provider payment error' : 'Provider declined payment');
            $subscriptionOrder
                ? $this->subscriptions->fail($subscriptionOrder, $reason, $object)
                : $this->promotions->fail($promotionOrder, $reason, $object);
            $event->update(['event_type' => 'failed', 'status' => 'processed', 'processed_at' => now(), 'failure_reason' => null]);

            return ['status' => 204];
        }

        $subscriptionOrder
            ? $this->subscriptions->settle($subscriptionOrder, $amountMinor, $currency, $eventId, $object)
            : $this->promotions->settle($promotionOrder, $amountMinor, $currency, $eventId, $object);
        $event->update(['event_type' => 'settled', 'status' => 'processed', 'processed_at' => now(), 'failure_reason' => null]);

        return ['status' => 204];
    }
}
