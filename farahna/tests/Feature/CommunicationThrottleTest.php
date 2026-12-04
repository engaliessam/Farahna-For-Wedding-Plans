<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CommunicationThrottleTest extends TestCase
{
    use RefreshDatabase;

    public static function objectLimiterProvider(): array
    {
        return [
            'chat send' => ['chat-send', 'chat_send', 'conversation'],
            'chat open' => ['chat-open', 'chat_open', 'booking'],
            'chat read' => ['chat-read', 'chat_read', 'conversation'],
            'support comment' => ['support-comment', 'support_comment', 'supportTicket'],
            'support update' => ['support-update', 'support_update', 'supportTicket'],
            'contact reveal' => ['contact-reveal', 'contact_reveal', 'vendor'],
            'claim otp' => ['claim-otp', 'claim_otp', 'vendor'],
            'claim verify' => ['claim-verify', 'claim_verify', 'vendor'],
        ];
    }

    #[DataProvider('objectLimiterProvider')]
    public function test_named_limiters_enforce_independent_user_and_object_buckets(string $limiter, string $configKey, string $parameter): void
    {
        config()->set("communications.rate_limits.{$configKey}", ['user' => 1, 'object' => 50]);
        $uri = '/_communication-rate/'.$limiter.'/{'.$parameter.'}';
        Route::post($uri, fn () => response()->json(['ok' => true]))->middleware('throttle:'.$limiter);
        $first = User::create(['name' => 'First', 'email' => $limiter.'-first@rate.test']);

        $this->actingAs($first)->postJson(str_replace('{'.$parameter.'}', 'alpha', $uri))->assertOk();
        $this->actingAs($first)->postJson(str_replace('{'.$parameter.'}', 'beta', $uri))->assertTooManyRequests();

        // A new application/user demonstrates the separate object axis: users
        // share the object bucket, while a distinct object remains available.
        config()->set("communications.rate_limits.{$configKey}", ['user' => 50, 'object' => 1]);
        $objectUri = '/_communication-object-rate/'.$limiter.'/{'.$parameter.'}';
        Route::post($objectUri, fn () => response()->json(['ok' => true]))->middleware('throttle:'.$limiter);
        $second = User::create(['name' => 'Second', 'email' => $limiter.'-second@rate.test']);
        $third = User::create(['name' => 'Third', 'email' => $limiter.'-third@rate.test']);

        $this->actingAs($second)->postJson(str_replace('{'.$parameter.'}', 'shared', $objectUri))->assertOk();
        $this->actingAs($third)->postJson(str_replace('{'.$parameter.'}', 'shared', $objectUri))->assertTooManyRequests();
        $this->actingAs($third)->postJson(str_replace('{'.$parameter.'}', 'other', $objectUri))->assertOk();
    }

    public function test_support_create_is_limited_by_user_and_target_booking(): void
    {
        config()->set('communications.rate_limits.support_create', ['user' => 50, 'object' => 1]);
        Route::post('/_communication-rate/support-create', fn () => response()->json(['ok' => true]))
            ->middleware('throttle:support-create');
        $first = User::create(['name' => 'First', 'email' => 'support-first@rate.test']);
        $second = User::create(['name' => 'Second', 'email' => 'support-second@rate.test']);

        $this->actingAs($first)->postJson('/_communication-rate/support-create', ['booking_id' => 101])->assertOk();
        $this->actingAs($second)->postJson('/_communication-rate/support-create', ['booking_id' => 101])->assertTooManyRequests();
        $this->actingAs($second)->postJson('/_communication-rate/support-create', ['booking_id' => 202])->assertOk();
    }
}
