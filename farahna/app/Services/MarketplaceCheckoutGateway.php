<?php

namespace App\Services;

use App\Models\PromotionOrder;
use App\Models\SubscriptionOrder;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class MarketplaceCheckoutGateway
{
    public function __construct(private readonly PaymentService $payments) {}

    public function configured(): bool
    {
        return $this->payments->configured();
    }

    public function testModeAllowed(): bool
    {
        return $this->payments->testModeAllowed();
    }

    public function verifyWebhook(array $object, string $hmac): bool
    {
        return $this->payments->verifyWebhook($object, $hmac);
    }

    /**
     * @return array{mode:'redirect',url:string,order_id:string}|array{mode:'test',order_id:string}
     */
    public function initiate(SubscriptionOrder|PromotionOrder $order, User $payer): array
    {
        if ($resumed = $this->resume($order)) {
            return $resumed;
        }

        if (! $this->configured()) {
            if (! $this->testModeAllowed()) {
                throw new \RuntimeException('Marketplace billing credentials are not configured.');
            }

            $order->update([
                'provider' => 'test',
                'status' => $order instanceof SubscriptionOrder ? 'processing' : 'processing',
                'checkout_started_at' => now(),
                'provider_payload' => ['mode' => 'test'],
            ]);

            return ['mode' => 'test', 'order_id' => $order->public_id];
        }

        $baseUrl = rtrim((string) config('services.paymob.base_url'), '/');
        $token = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/auth/tokens', [
            'api_key' => config('services.paymob.api_key'),
        ])->throw()->json('token');
        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('Paymob did not return an authentication token.');
        }

        $providerOrderId = $order->provider === 'paymob' ? $order->provider_ref : null;
        if (! $providerOrderId) {
            $prefix = $order instanceof SubscriptionOrder ? 'subscription' : 'promotion';
            $providerOrderId = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/ecommerce/orders', [
                'auth_token' => $token,
                'delivery_needed' => false,
                'amount_cents' => $order->amount_minor,
                'currency' => strtoupper($order->currency),
                'merchant_order_id' => $prefix.'-'.$order->public_id,
                'items' => [],
            ])->throw()->json('id');
            if (! is_int($providerOrderId) && ! is_string($providerOrderId)) {
                throw new \RuntimeException('Paymob did not return an order ID.');
            }
            $order->update(['provider' => 'paymob', 'provider_ref' => (string) $providerOrderId]);
        }

        $name = explode(' ', trim((string) ($payer->name ?: 'Farahna Vendor')), 2);
        $paymentKey = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => $order->amount_minor,
            'expiration' => 3600,
            'order_id' => $providerOrderId,
            'currency' => strtoupper($order->currency),
            'integration_id' => (int) config('services.paymob.integration_id'),
            'billing_data' => [
                'first_name' => $name[0] ?: 'Farahna',
                'last_name' => $name[1] ?? 'Vendor',
                'email' => $payer->email ?: 'vendor@farahna.eg',
                'phone_number' => $payer->phone ?: '+200000000000',
                'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA', 'building' => 'NA',
                'shipping_method' => 'NA', 'postal_code' => 'NA', 'city' => 'Mansoura',
                'country' => 'EG', 'state' => 'Dakahlia',
            ],
        ])->throw()->json('token');
        if (! is_string($paymentKey) || $paymentKey === '') {
            throw new \RuntimeException('Paymob did not return a checkout token.');
        }

        $url = $baseUrl.'/api/acceptance/iframes/'.config('services.paymob.iframe_id').'?payment_token='.$paymentKey;
        $order->update([
            'status' => 'processing',
            'checkout_started_at' => now(),
            'provider_payload' => ['mode' => 'redirect', 'checkout_url' => $url],
        ]);

        return ['mode' => 'redirect', 'url' => $url, 'order_id' => $order->public_id];
    }

    /**
     * @return array{mode:'redirect',url:string,order_id:string}|array{mode:'test',order_id:string}|null
     */
    public function resume(SubscriptionOrder|PromotionOrder $order): ?array
    {
        if (! in_array($order->status, ['pending', 'pending_payment', 'processing'], true)) {
            return null;
        }
        if ($order->provider === 'test') {
            return $this->testModeAllowed() ? ['mode' => 'test', 'order_id' => $order->public_id] : null;
        }

        $url = data_get($order->provider_payload, 'checkout_url');

        return is_string($url) && $url !== ''
            ? ['mode' => 'redirect', 'url' => $url, 'order_id' => $order->public_id]
            : null;
    }
}
