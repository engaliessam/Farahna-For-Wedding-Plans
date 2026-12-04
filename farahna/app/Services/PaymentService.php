<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Paymob Accept integration (cards + Vodafone/Orange wallets + InstaPay via the
 * unified checkout). Local/testing can use an explicit simulated path when keys
 * are absent; production fails closed rather than accepting a test payment.
 *
 * Live flow: auth token → create order → payment key → hosted iframe URL.
 */
class PaymentService
{
    public function configured(): bool
    {
        return (bool) config('services.paymob.api_key')
            && (bool) config('services.paymob.integration_id')
            && (bool) config('services.paymob.iframe_id')
            && (bool) config('services.paymob.hmac');
    }

    public function refundsConfigured(): bool
    {
        return (bool) config('services.paymob.api_key');
    }

    /**
     * @return array{mode:'redirect',url:string}|array{mode:'test',payment_id:int}
     */
    public function initiate(Payment $payment): array
    {
        if ($resumed = $this->resume($payment)) {
            return $resumed;
        }

        if (! $this->configured()) {
            if (! $this->testModeAllowed()) {
                throw new \RuntimeException('Payment gateway credentials are not configured.');
            }

            $payment->update(['provider' => 'test', 'meta' => [...($payment->meta ?? []), 'mode' => 'test']]);

            return ['mode' => 'test', 'payment_id' => $payment->id];
        }

        $amountCents = $payment->amount_minor ?? (int) round((float) $payment->amount * 100);
        $currency = strtoupper($payment->currency);
        $user = $payment->user;
        $name = explode(' ', trim((string) ($user->name ?? 'Farahna Guest')), 2);
        $baseUrl = rtrim((string) config('services.paymob.base_url'), '/');

        $token = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/auth/tokens', [
            'api_key' => config('services.paymob.api_key'),
        ])->throw()->json('token');
        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('Paymob did not return an authentication token.');
        }

        $orderId = $payment->provider === 'paymob' ? $payment->provider_ref : null;
        if (! $orderId) {
            $orderId = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/ecommerce/orders', [
                'auth_token' => $token,
                'delivery_needed' => false,
                'amount_cents' => $amountCents,
                'currency' => $currency,
                // Stable across application retries; Paymob can use this to recognize
                // a repeated request for the same local payment attempt.
                'merchant_order_id' => 'payment-'.$payment->id,
                'items' => [],
            ])->throw()->json('id');
            if (! is_int($orderId) && ! is_string($orderId)) {
                throw new \RuntimeException('Paymob did not return an order ID.');
            }

            $payment->update(['provider' => 'paymob', 'provider_ref' => (string) $orderId]);
        }

        $paymentKey = Http::acceptJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => $amountCents,
            'expiration' => 3600,
            'order_id' => $orderId,
            'currency' => $currency,
            'integration_id' => (int) config('services.paymob.integration_id'),
            'billing_data' => [
                'first_name' => $name[0] ?: 'Farahna',
                'last_name' => $name[1] ?? 'Guest',
                'email' => $user->email ?: 'guest@farahna.eg',
                'phone_number' => $user->phone ?: '+200000000000',
                'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA', 'building' => 'NA',
                'shipping_method' => 'NA', 'postal_code' => 'NA', 'city' => 'Cairo',
                'country' => 'EG', 'state' => 'NA',
            ],
        ])->throw()->json('token');
        if (! is_string($paymentKey) || $paymentKey === '') {
            throw new \RuntimeException('Paymob did not return a checkout token.');
        }

        $url = $baseUrl.'/api/acceptance/iframes/'
            .config('services.paymob.iframe_id').'?payment_token='.$paymentKey;
        $payment->update(['meta' => [...($payment->meta ?? []), 'mode' => 'redirect', 'checkout_url' => $url]]);

        return [
            'mode' => 'redirect',
            'url' => $url,
        ];
    }

    /** @return array{mode:'redirect',url:string}|array{mode:'test',payment_id:int}|null */
    public function resume(Payment $payment): ?array
    {
        if ($payment->provider === 'test') {
            return $this->testModeAllowed() ? ['mode' => 'test', 'payment_id' => $payment->id] : null;
        }

        $url = data_get($payment->meta, 'checkout_url');

        return is_string($url) && $url !== '' ? ['mode' => 'redirect', 'url' => $url] : null;
    }

    public function testModeAllowed(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    /** Verify the Paymob transaction-callback HMAC (sha512 over the documented field order). */
    public function verifyWebhook(array $obj, string $hmac): bool
    {
        $secret = config('services.paymob.hmac');
        if (! $secret || $hmac === '') {
            return false;
        }

        $keys = [
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
            'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
            'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ];

        $concat = '';
        foreach ($keys as $k) {
            $v = data_get($obj, $k);
            $concat .= is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        }

        return hash_equals(hash_hmac('sha512', $concat, $secret), $hmac);
    }

    /**
     * Submit a partial or full refund against the original Paymob transaction.
     * A successful API response is an acknowledgement; the signed callback is
     * still the source of truth for settlement.
     */
    public function refund(Payment $payment, int $amountMinor): array
    {
        if ($payment->provider === 'test') {
            if (! $this->testModeAllowed()) {
                throw new \RuntimeException('Test refunds are disabled outside local and testing environments.');
            }

            return ['mode' => 'test', 'accepted' => true, 'provider_ref' => 'test-refund-'.Str::uuid()];
        }
        if (! $this->refundsConfigured()) {
            throw new \RuntimeException('Paymob refund credentials are not configured.');
        }

        if (! $payment->provider_transaction_id) {
            throw new \RuntimeException('The original Paymob transaction ID is missing.');
        }

        $token = Http::acceptJson()->connectTimeout(5)->timeout(15)->post(rtrim(config('services.paymob.base_url'), '/').'/api/auth/tokens', [
            'api_key' => config('services.paymob.api_key'),
        ])->throw()->json('token');

        $payload = Http::acceptJson()->connectTimeout(5)->timeout(20)->post(
            rtrim(config('services.paymob.base_url'), '/').'/'.ltrim(config('services.paymob.refund_path'), '/'),
            ['auth_token' => $token, 'transaction_id' => (int) $payment->provider_transaction_id, 'amount_cents' => $amountMinor],
        )->throw()->json();

        if (! ($payload['success'] ?? false)) {
            throw new \RuntimeException((string) ($payload['message'] ?? 'Paymob rejected the refund request.'));
        }

        return ['mode' => 'paymob', 'accepted' => true, 'provider_ref' => isset($payload['id']) ? (string) $payload['id'] : null, 'response' => $payload];
    }
}
