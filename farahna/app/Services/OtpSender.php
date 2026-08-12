<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Phone OTP: generate → store (hashed, in cache, with expiry + attempt cap) →
 * dispatch. In local/dev with no provider configured the code is written to the
 * log (and returned as dev_code). When WHATSAPP_TOKEN or SMS_GATEWAY_KEY are set
 * it sends through that channel.
 */
class OtpSender
{
    private const TTL = 300;        // seconds the code is valid (5 min)

    private const MAX_ATTEMPTS = 5; // wrong tries before the code is burned

    /** Create + store + send a code. Returns metadata for the API response. */
    public function send(string $phone, string $channel = 'sms'): array
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($phone), ['hash' => Hash::make($code), 'attempts' => 0], self::TTL);
        $this->dispatch($phone, $code, $channel);

        return [
            'expires_in' => self::TTL,
            'resend_after' => 60,
            // Convenience for local testing only — never exposed in production.
            'dev_code' => app()->isLocal() ? $code : null,
        ];
    }

    /** True if the code matches a live, un-exhausted record (consumes it). */
    public function verify(string $phone, string $code): bool
    {
        $rec = Cache::get($this->key($phone));
        if (! $rec) {
            return false;
        }
        if (($rec['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Cache::forget($this->key($phone));

            return false;
        }
        if (! Hash::check($code, $rec['hash'])) {
            $rec['attempts']++;
            Cache::put($this->key($phone), $rec, self::TTL);

            return false;
        }
        Cache::forget($this->key($phone));

        return true;
    }

    /** Email OTP — used for registration verification. */
    public function sendEmail(string $email): array
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->emailKey($email), ['hash' => Hash::make($code), 'attempts' => 0], self::TTL);
        $this->dispatchEmail($email, $code);

        return ['expires_in' => self::TTL, 'resend_after' => 60, 'dev_code' => app()->isLocal() ? $code : null];
    }

    public function verifyEmail(string $email, string $code): bool
    {
        $rec = Cache::get($this->emailKey($email));
        if (! $rec) {
            return false;
        }
        if (($rec['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Cache::forget($this->emailKey($email));

            return false;
        }
        if (! Hash::check($code, $rec['hash'])) {
            $rec['attempts']++;
            Cache::put($this->emailKey($email), $rec, self::TTL);

            return false;
        }
        Cache::forget($this->emailKey($email));

        return true;
    }

    private function emailKey(string $email): string
    {
        return 'otp:email:'.strtolower(trim($email));
    }

    private function dispatchEmail(string $email, string $code): void
    {
        $text = "Your Farahna verification code is {$code} (valid 5 minutes).";
        try {
            Mail::raw($text, fn ($m) => $m->to($email)->subject('Farahna verification code'));
        } catch (\Throwable $e) {
            // mailer not configured — fall through to the log
        }
        Log::info("[Email OTP→{$email}] {$code}");
    }

    private function key(string $phone): string
    {
        return 'otp:'.preg_replace('/\D/', '', $phone);
    }

    private function dispatch(string $phone, string $code, string $channel): void
    {
        $text = "Farahna code: {$code} (valid 5 minutes)";

        // WhatsApp Cloud API
        if ($channel === 'whatsapp' && config('services.whatsapp.token') && config('services.whatsapp.phone_id')) {
            Http::withToken(config('services.whatsapp.token'))->post(
                'https://graph.facebook.com/v20.0/'.config('services.whatsapp.phone_id').'/messages',
                ['messaging_product' => 'whatsapp', 'to' => preg_replace('/\D/', '', $phone),
                    'type' => 'text', 'text' => ['body' => $text]]
            );

            return;
        }

        // Generic SMS gateway
        if (config('services.sms.key')) {
            Http::withToken(config('services.sms.key'))->post(config('services.sms.url', 'https://example-sms-gateway.test/send'), [
                'to' => $phone, 'message' => $text,
            ]);

            return;
        }

        // Dev fallback — no provider configured.
        Log::info("[OTP] {$phone} ({$channel}): {$code}");
    }
}
