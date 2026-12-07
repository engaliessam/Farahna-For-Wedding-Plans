<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use App\Services\OtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth_security.otp.expose_dev_code' => true,
            'sanctum.expiration' => 30,
            'sanctum.max_tokens_per_user' => 2,
        ]);
        Cache::clear();
        Mail::fake();

        Route::post('/_auth-test/password/forgot', [AuthController::class, 'forgotPassword']);
        Route::post('/_auth-test/password/reset', [AuthController::class, 'resetPassword']);
        Route::post('/_auth-test/limited-login', fn () => response()->noContent())
            ->middleware('throttle:auth.login');
        Route::middleware(['auth:sanctum', 'account.active', 'account.verified'])
            ->get('/_auth-test/verified', fn () => response()->json(['ok' => true]));
    }

    public function test_registration_requires_accepting_the_terms_and_records_the_version(): void
    {
        $payload = [
            'name' => 'Terms Customer',
            'email' => 'terms@example.com',
            'password' => 'CorrectHorse1',
            'password_confirmation' => 'CorrectHorse1',
        ];

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accept_terms');

        $this->postJson('/api/v1/auth/register', $payload + ['accept_terms' => true])->assertCreated();

        $user = \App\Models\User::where('email', 'terms@example.com')->firstOrFail();
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('legal.version'), $user->terms_version);
    }

    public function test_registration_verification_and_me_use_a_safe_explicit_user_shape(): void
    {
        $registration = $this->postJson('/api/v1/auth/register', [
            'name' => 'Secure Customer',
            'email' => '  CUSTOMER@EXAMPLE.COM ',
            'phone' => '01012345678',
            'password' => 'CorrectHorse1',
            'password_confirmation' => 'CorrectHorse1',
            'role' => 'customer',
            'accept_terms' => true,
        ])->assertCreated()
            ->assertJsonPath('data.email', 'customer@example.com')
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $verification = $this->postJson('/api/v1/auth/email/verify', [
            'email' => 'CUSTOMER@example.com',
            'code' => $registration->json('dev_code'),
            'device_name' => 'Firefox laptop',
        ])->assertOk()
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonMissingPath('data.password')
            ->assertJsonStructure(['token', 'token_expires_at']);

        $user = User::where('email', 'customer@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->tokens()->firstOrFail()->expires_at);
        $this->assertSame(['api', 'role:customer'], $user->tokens()->firstOrFail()->abilities);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.auth_version');

        $this->assertNotEmpty($verification->json('token'));
    }

    public function test_login_requires_a_verified_active_identity_and_caps_expiring_tokens(): void
    {
        $user = User::create([
            'name' => 'Login Customer',
            'email' => 'login@example.com',
            'password' => 'CorrectHorse1',
            'status' => 'active',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => $user->email,
            'password' => 'CorrectHorse1',
        ])->assertForbidden()->assertJsonPath('error_code', 'EMAIL_VERIFICATION_REQUIRED');

        $user->forceFill(['email_verified_at' => now()])->save();

        foreach (['phone', 'tablet', 'laptop'] as $device) {
            $this->postJson('/api/v1/auth/login', [
                'login' => strtoupper($user->email),
                'password' => 'CorrectHorse1',
                'device_name' => $device,
            ])->assertOk()->assertJsonStructure(['token', 'token_expires_at']);
        }

        $this->assertSame(2, $user->tokens()->count());
        $this->assertSame(2, $user->tokens()->whereNotNull('expires_at')->count());

        $user->forceFill(['status' => 'suspended'])->save();
        $this->postJson('/api/v1/auth/login', [
            'login' => $user->email,
            'password' => 'CorrectHorse1',
        ])->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');
    }

    public function test_bearer_logout_revokes_only_the_presented_token_without_requiring_a_session(): void
    {
        $user = $this->verifiedUser();
        $firstToken = $user->createToken('first', ['api'], now()->addHour())->plainTextToken;
        $user->createToken('second', ['api'], now()->addHour());

        $this->withToken($firstToken)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_verified_identity_middleware_rejects_and_revokes_an_old_unverified_token(): void
    {
        $user = User::create([
            'name' => 'Pending Customer',
            'email' => 'pending@example.com',
            'password' => 'CorrectHorse1',
            'status' => 'active',
        ]);
        $token = $user->createToken('legacy-token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/_auth-test/verified')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'IDENTITY_VERIFICATION_REQUIRED');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_otp_has_a_real_cooldown_and_is_burned_after_bounded_attempts(): void
    {
        $otp = app(OtpSender::class);
        $metadata = $otp->send('+201012345678');

        try {
            $otp->send('+201012345678');
            $this->fail('The second OTP request should have been rate limited by the cooldown.');
        } catch (TooManyRequestsHttpException $exception) {
            $this->assertSame(60, $exception->getHeaders()['Retry-After']);
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertFalse($otp->verify('+201012345678', '000000'));
        }

        $this->assertFalse($otp->verify('+201012345678', $metadata['dev_code']));
    }

    public function test_password_reset_is_one_time_and_revokes_every_existing_token(): void
    {
        $user = $this->verifiedUser();
        $user->createToken('phone');
        $user->createToken('laptop');

        $forgot = $this->postJson('/_auth-test/password/forgot', [
            'email' => strtoupper($user->email),
        ])->assertOk();

        $this->postJson('/_auth-test/password/reset', [
            'email' => $user->email,
            'code' => $forgot->json('dev_code'),
            'password' => 'NewSecurePass2',
            'password_confirmation' => 'NewSecurePass2',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecurePass2', $user->password));
        $this->assertSame(2, $user->auth_version);
        $this->assertSame(0, $user->tokens()->count());

        $this->postJson('/_auth-test/password/reset', [
            'email' => $user->email,
            'code' => $forgot->json('dev_code'),
            'password' => 'AnotherSecure3',
            'password_confirmation' => 'AnotherSecure3',
        ])->assertUnprocessable()->assertJsonPath('error_code', 'OTP_INVALID');
    }

    public function test_named_login_limiter_bounds_repeated_attempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/_auth-test/limited-login', [
                'login' => 'limited@example.com',
            ])->assertNoContent();
        }

        $this->postJson('/_auth-test/limited-login', [
            'login' => 'limited@example.com',
        ])->assertTooManyRequests();
    }

    private function verifiedUser(): User
    {
        return User::create([
            'name' => 'Verified Customer',
            'email' => 'verified-'.strtolower(str()->random(8)).'@example.com',
            'password' => 'CorrectHorse1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
    }
}
