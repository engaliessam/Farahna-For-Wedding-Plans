<?php

namespace App\Services;

use App\Exceptions\OtpDeliveryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Issues short-lived, one-time authentication codes without persisting the
 * plaintext code or putting recipient PII in cache keys and application logs.
 */
class OtpSender
{
    public function __construct(private readonly TransactionalOutbox $outbox) {}

    public function send(string $phone, string $channel = 'sms'): array
    {
        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            throw new InvalidArgumentException('Unsupported OTP channel.');
        }

        return $this->issue(
            $this->phoneKey($phone, 'authentication'),
            fn (string $code) => $this->dispatchPhone($phone, $code, $channel),
        );
    }

    public function verify(string $phone, string $code): bool
    {
        return $this->verifyCode($this->phoneKey($phone, 'authentication'), $code);
    }

    public function sendVendorClaim(string $phone, string $channel = 'sms'): array
    {
        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            throw new InvalidArgumentException('Unsupported OTP channel.');
        }

        return $this->issue(
            $this->phoneKey($phone, 'vendor-claim'),
            fn (string $code) => $this->dispatchPhone($phone, $code, $channel),
        );
    }

    public function verifyVendorClaim(string $phone, string $code): bool
    {
        return $this->verifyCode($this->phoneKey($phone, 'vendor-claim'), $code);
    }

    /** Proves a new vendor controls the business phone they put on their application. */
    public function sendVendorPhone(string $phone, string $channel = 'sms'): array
    {
        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            throw new InvalidArgumentException('Unsupported OTP channel.');
        }

        return $this->issue(
            $this->phoneKey($phone, 'vendor-phone'),
            fn (string $code) => $this->dispatchPhone($phone, $code, $channel),
        );
    }

    public function verifyVendorPhone(string $phone, string $code): bool
    {
        return $this->verifyCode($this->phoneKey($phone, 'vendor-phone'), $code);
    }

    public function sendEmail(string $email): array
    {
        return $this->issue(
            $this->emailKey($email, 'verification'),
            fn (string $code) => $this->dispatchEmail($email, $code, 'verification'),
        );
    }

    public function verifyEmail(string $email, string $code): bool
    {
        return $this->verifyCode($this->emailKey($email, 'verification'), $code);
    }

    public function sendPasswordReset(string $email): array
    {
        return $this->issue(
            $this->emailKey($email, 'password-reset'),
            fn (string $code) => $this->dispatchEmail($email, $code, 'password-reset'),
        );
    }

    public function verifyPasswordReset(string $email, string $code): bool
    {
        return $this->verifyCode($this->emailKey($email, 'password-reset'), $code);
    }

    private function issue(string $key, callable $deliver): array
    {
        $ttl = $this->ttl();
        $cooldown = $this->cooldown();

        if (! Cache::add($this->cooldownKey($key), true, $cooldown)) {
            throw new TooManyRequestsHttpException($cooldown, 'Please wait before requesting another code.');
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($key, [
            'hash' => Hash::make($code),
            'expires_at' => now()->addSeconds($ttl)->getTimestamp(),
        ], $ttl);
        Cache::put($this->attemptKey($key), 0, $ttl);

        try {
            $deliver($code);
        } catch (Throwable $exception) {
            $this->forget($key, includeCooldown: true);

            throw new OtpDeliveryException('The authentication code could not be delivered.', 0, $exception);
        }

        $metadata = [
            'expires_in' => $ttl,
            'resend_after' => $cooldown,
        ];

        if ($this->mayExposeDevelopmentCode()) {
            $metadata['dev_code'] = $code;
        }

        return $metadata;
    }

    private function verifyCode(string $key, string $code): bool
    {
        $lock = Cache::lock($key.':verify-lock', 5);

        if (! $lock->get()) {
            return false;
        }

        try {
            $record = Cache::get($key);

            if (! is_array($record) || ! isset($record['hash'], $record['expires_at'])) {
                $this->forget($key);

                return false;
            }

            $remainingSeconds = (int) $record['expires_at'] - now()->getTimestamp();

            if ($remainingSeconds <= 0) {
                $this->forget($key);

                return false;
            }

            $attemptKey = $this->attemptKey($key);
            $attempts = (int) Cache::get($attemptKey, 0);

            if ($attempts >= $this->maxAttempts()) {
                $this->forget($key);

                return false;
            }

            if (! Hash::check($code, $record['hash'])) {
                $attempts = (int) Cache::increment($attemptKey);

                if ($attempts >= $this->maxAttempts()) {
                    $this->forget($key);
                }

                return false;
            }

            $this->forget($key);

            return true;
        } finally {
            $lock->release();
        }
    }

    private function dispatchEmail(string $email, string $code, string $purpose): void
    {
        $mailer = (string) config('mail.default');

        if (! $this->isDevelopmentEnvironment() && $this->mailerDoesNotDeliverPrivately($mailer)) {
            throw new OtpDeliveryException('A private email delivery provider is not configured.');
        }

        $subject = $purpose === 'password-reset'
            ? 'Farahna password reset code'
            : 'Farahna verification code';
        $text = $purpose === 'password-reset'
            ? "Your Farahna password reset code is {$code} (valid 5 minutes)."
            : "Your Farahna verification code is {$code} (valid 5 minutes).";

        $this->outbox->email(
            $email,
            $subject,
            $text,
            classification: 'security',
            dedupeKey: 'otp-email:'.hash('sha256', mb_strtolower($email).'|'.$purpose.'|'.$code),
        );
    }

    private function dispatchPhone(string $phone, string $code, string $channel): void
    {
        $text = "Farahna code: {$code} (valid 5 minutes)";

        $configured = $channel === 'whatsapp'
            ? (bool) config('services.whatsapp.token') && (bool) config('services.whatsapp.phone_id')
            : (bool) config('services.sms.key') && (bool) config('services.sms.url');
        if (! $configured && ! $this->isDevelopmentEnvironment()) {
            throw new OtpDeliveryException('The requested phone delivery provider is not configured.');
        }

        $dedupeKey = 'otp-'.$channel.':'.hash('sha256', preg_replace('/\D/', '', $phone).'|'.$code);
        if ($channel === 'whatsapp') {
            $this->outbox->whatsapp($phone, $text, classification: 'security', dedupeKey: $dedupeKey, otpCode: $code);
        } else {
            $this->outbox->sms($phone, $text, classification: 'security', dedupeKey: $dedupeKey);
        }
    }

    private function mailerDoesNotDeliverPrivately(string $mailer, array $seen = []): bool
    {
        if (isset($seen[$mailer])) {
            return true;
        }

        $seen[$mailer] = true;
        $transport = (string) config("mail.mailers.{$mailer}.transport", $mailer);

        if (in_array($transport, ['log', 'array'], true)) {
            return true;
        }

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            foreach ((array) config("mail.mailers.{$mailer}.mailers", []) as $nestedMailer) {
                if ($this->mailerDoesNotDeliverPrivately((string) $nestedMailer, $seen)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function phoneKey(string $phone, string $purpose): string
    {
        return 'otp:phone:'.$purpose.':'.$this->identityDigest(preg_replace('/\D/', '', $phone));
    }

    private function emailKey(string $email, string $purpose): string
    {
        return 'otp:email:'.$purpose.':'.$this->identityDigest(mb_strtolower(trim($email), 'UTF-8'));
    }

    private function identityDigest(string $identity): string
    {
        return hash_hmac('sha256', $identity, (string) config('app.key'));
    }

    private function attemptKey(string $key): string
    {
        return $key.':attempts';
    }

    private function cooldownKey(string $key): string
    {
        return $key.':cooldown';
    }

    private function forget(string $key, bool $includeCooldown = false): void
    {
        Cache::forget($key);
        Cache::forget($this->attemptKey($key));

        if ($includeCooldown) {
            Cache::forget($this->cooldownKey($key));
        }
    }

    private function ttl(): int
    {
        return max(60, (int) config('auth_security.otp.ttl_seconds', 300));
    }

    private function cooldown(): int
    {
        return max(1, (int) config('auth_security.otp.cooldown_seconds', 60));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('auth_security.otp.max_attempts', 5));
    }

    private function mayExposeDevelopmentCode(): bool
    {
        return $this->isDevelopmentEnvironment()
            && (bool) config('auth_security.otp.expose_dev_code', false);
    }

    private function isDevelopmentEnvironment(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
