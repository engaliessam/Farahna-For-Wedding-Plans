<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Paymob Accept integration (cards + Vodafone/Orange wallets + InstaPay via the
 * unified checkout). Falls back to "test mode" when no keys are configured, so
 * the booking → payment flow is demonstrable without a live gateway.
 *
 * Live flow: auth token → create order → payment key → hosted iframe URL.
 */
class PaymentService
{
    public function configured(): bool
    {
        return (bool) config('services.paymob.api_key')
            && (bool) config('services.paymob.integration_id')
            && (bool) config('services.paymob.iframe_id');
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
        if (! $this->configured()) {
            return ['mode' => 'test', 'payment_id' => $payment->id];
        }

        $amountCents = (int) round($payment->amount * 100);
        $user = $payment->user;
        $name = explode(' ', trim((string) ($user->name ?? 'Farahna Guest')), 2);

        $token = Http::acceptJson()->post('https://accept.paymob.com/api/auth/tokens', [
            'api_key' => config('services.paymob.api_key'),
        ])->throw()->json('token');

        $orderId = Http::acceptJson()->post('https://accept.paymob.com/api/ecommerce/orders', [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => $amountCents,
            'currency' => 'EGP',
            'merchant_order_id' => $payment->id.'-'.now()->timestamp,
            'items' => [],
        ])->throw()->json('id');

        $paymentKey = Http::acceptJson()->post('https://accept.paymob.com/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => $amountCents,
            'expiration' => 3600,
            'order_id' => $orderId,
            'currency' => 'EGP',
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

        $payment->update(['provider' => 'paymob', 'provider_ref' => (string) $orderId]);

        return [
            'mode' => 'redirect',
            'url' => 'https://accept.paymob.com/api/acceptance/iframes/'
                .config('services.paymob.iframe_id').'?payment_token='.$paymentKey,
        ];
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
            return ['mode' => 'test', 'accepted' => true, 'provider_ref' => 'test-refund-'.Str::uuid()];
        }
        if (! $this->refundsConfigured()) {
            throw new \RuntimeException('Paymob refund credentials are not configured.');
        }

        if (! $payment->provider_transaction_id) {
            throw new \RuntimeException('The original Paymob transaction ID is missing.');
        }

        $token = Http::acceptJson()->post(rtrim(config('services.paymob.base_url'), '/').'/api/auth/tokens', [
            'api_key' => config('services.paymob.api_key'),
        ])->throw()->json('token');

        $payload = Http::acceptJson()->post(
            rtrim(config('services.paymob.base_url'), '/').'/'.ltrim(config('services.paymob.refund_path'), '/'),
            ['auth_token' => $token, 'transaction_id' => (int) $payment->provider_transaction_id, 'amount_cents' => $amountMinor],
        )->throw()->json();

        if (! ($payload['success'] ?? false)) {
            throw new \RuntimeException((string) ($payload['message'] ?? 'Paymob rejected the refund request.'));
        }

        return ['mode' => 'paymob', 'accepted' => true, 'provider_ref' => isset($payload['id']) ? (string) $payload['id'] : null, 'response' => $payload];
    }
}
