<?php

namespace App\Providers;

use App\Models\Booking;
use App\Observers\BookingConversationObserver;
use App\Observers\BookingObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Commission & ROI engine — attributes revenue and flips the ROI
        // threshold as bookings are created and completed.
        Booking::observe(BookingObserver::class);
        Booking::observe(BookingConversationObserver::class);

        // AI endpoints: short bursts are fine, the daily cap lives in AiClient.
        RateLimiter::for('ai-planner', fn (Request $request) => Limit::perMinute(12)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('ai-vendor', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('chat-send', fn (Request $request) => $this->communicationLimits($request, 'chat_send', $this->routeObject($request, 'conversation')));
        RateLimiter::for('chat-open', fn (Request $request) => $this->communicationLimits($request, 'chat_open', $this->routeObject($request, 'booking')));
        RateLimiter::for('chat-read', fn (Request $request) => $this->communicationLimits($request, 'chat_read', $this->routeObject($request, 'conversation')));
        RateLimiter::for('support-create', fn (Request $request) => $this->communicationLimits(
            $request,
            'support_create',
            $request->filled('booking_id') ? 'booking:'.$request->input('booking_id') : 'account:'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));
        RateLimiter::for('support-comment', fn (Request $request) => $this->communicationLimits($request, 'support_comment', $this->routeObject($request, 'supportTicket')));
        RateLimiter::for('support-update', fn (Request $request) => $this->communicationLimits($request, 'support_update', $this->routeObject($request, 'supportTicket')));
        RateLimiter::for('contact-reveal', fn (Request $request) => $this->communicationLimits($request, 'contact_reveal', $this->routeObject($request, 'vendor')));
        RateLimiter::for('claim-otp', fn (Request $request) => $this->communicationLimits($request, 'claim_otp', $this->routeObject($request, 'vendor')));
        RateLimiter::for('claim-verify', fn (Request $request) => $this->communicationLimits($request, 'claim_verify', $this->routeObject($request, 'vendor')));
        RateLimiter::for('booking-write', fn (Request $request) => Limit::perMinute(12)
            ->by('booking-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('quote-write', fn (Request $request) => Limit::perMinute(12)
            ->by('quote-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('payment-initiate', fn (Request $request) => Limit::perMinute(8)
            ->by('payment-initiate:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('dispute-write', fn (Request $request) => Limit::perMinute(6)
            ->by('dispute-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('payment-webhook', fn (Request $request) => Limit::perMinute(120)
            ->by('payment-webhook:'.($request->ip() ?? 'unknown')));

        RateLimiter::for('auth.register', fn (Request $request) => [
            Limit::perMinute(3)->by($this->rateKey($request, 'register-minute')),
            Limit::perHour(10)->by($this->rateKey($request, 'register-hour')),
        ]);
        RateLimiter::for('auth.login', fn (Request $request) => [
            Limit::perMinute(5)->by($this->rateKey($request, 'login-minute', 'login')),
            Limit::perHour(60)->by($this->rateKey($request, 'login-hour')),
        ]);
        RateLimiter::for('auth.otp.request', fn (Request $request) => [
            Limit::perMinute(3)->by($this->rateKey($request, 'otp-request-minute', 'phone')),
            Limit::perHour(10)->by($this->rateKey($request, 'otp-request-hour', 'phone')),
            Limit::perHour(50)->by($this->rateKey($request, 'otp-request-ip-hour')),
        ]);
        RateLimiter::for('auth.otp.verify', fn (Request $request) => [
            Limit::perMinute(5)->by($this->rateKey($request, 'otp-verify-minute', 'phone')),
            Limit::perHour(30)->by($this->rateKey($request, 'otp-verify-ip-hour')),
        ]);
        RateLimiter::for('auth.email.request', fn (Request $request) => [
            Limit::perMinute(3)->by($this->rateKey($request, 'email-request-minute', 'email')),
            Limit::perHour(10)->by($this->rateKey($request, 'email-request-hour', 'email')),
            Limit::perHour(50)->by($this->rateKey($request, 'email-request-ip-hour')),
        ]);
        RateLimiter::for('auth.email.verify', fn (Request $request) => [
            Limit::perMinute(5)->by($this->rateKey($request, 'email-verify-minute', 'email')),
            Limit::perHour(30)->by($this->rateKey($request, 'email-verify-ip-hour')),
        ]);
        RateLimiter::for('auth.password.forgot', fn (Request $request) => [
            Limit::perMinute(3)->by($this->rateKey($request, 'password-forgot-minute', 'email')),
            Limit::perHour(10)->by($this->rateKey($request, 'password-forgot-hour', 'email')),
            Limit::perHour(50)->by($this->rateKey($request, 'password-forgot-ip-hour')),
        ]);
        RateLimiter::for('auth.password.reset', fn (Request $request) => [
            Limit::perMinute(5)->by($this->rateKey($request, 'password-reset-minute', 'email')),
            Limit::perHour(30)->by($this->rateKey($request, 'password-reset-ip-hour')),
        ]);
    }

    private function rateKey(Request $request, string $bucket, ?string $identityField = null): string
    {
        $identity = $identityField === null
            ? ''
            : mb_strtolower(preg_replace('/\s+/', '', (string) $request->input($identityField)), 'UTF-8');

        return hash('sha256', $bucket.'|'.($request->ip() ?? 'unknown').'|'.$identity);
    }

    /** @return array<int, Limit> */
    private function communicationLimits(Request $request, string $bucket, string|int|null $object): array
    {
        $configured = (array) config("communications.rate_limits.{$bucket}", []);
        $user = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown');
        $object = (string) ($object ?? 'unknown');

        return [
            Limit::perMinute(max(1, (int) ($configured['user'] ?? 10)))
                ->by('communications:'.$bucket.':user:'.hash('sha256', $user)),
            Limit::perMinute(max(1, (int) ($configured['object'] ?? 30)))
                ->by('communications:'.$bucket.':object:'.hash('sha256', $object)),
        ];
    }

    private function routeObject(Request $request, string $parameter): string|int|null
    {
        $object = $request->route($parameter);

        return is_object($object) && method_exists($object, 'getRouteKey')
            ? $object->getRouteKey()
            : $object;
    }
}
