<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpDeliveryException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Services\IdentityNormalizer;
use App\Services\OtpSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentication endpoints for password and one-time-code sign-in.
 */
class AuthController extends Controller
{
    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function register(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge([
            'email' => $normalizer->email($request->input('email')),
            'phone' => $normalizer->phone($request->input('phone')),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'locale' => ['sometimes', 'in:ar,en'],
            'role' => ['sometimes', 'in:customer,vendor'],
            'accept_terms' => ['accepted'],
        ], [
            'accept_terms.accepted' => 'Please accept the Terms of Use to continue.',
        ]);

        try {
            [$user, $metadata] = DB::transaction(function () use ($data, $otp): array {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'locale' => $data['locale'] ?? 'ar',
                    'role' => $data['role'] ?? 'customer',
                ]);
                $user->forceFill([
                    'terms_accepted_at' => now(),
                    'terms_version' => config('legal.version'),
                ])->save();

                return [$user, $otp->sendEmail($user->email)];
            });
        } catch (OtpDeliveryException $exception) {
            return $this->deliveryUnavailable($exception, 'email');
        }

        return response()->json(array_merge([
            'data' => $this->userData($request, $user),
            'needs_email_verification' => true,
            'message' => 'We sent a verification code to your email.',
        ], $metadata), 201);
    }

    public function requestEmailVerification(
        Request $request,
        OtpSender $otp,
        IdentityNormalizer $normalizer,
    ): JsonResponse {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $user = User::query()->where('email', $data['email'])->first();
        $metadata = $this->genericOtpMetadata();

        if ($user && $user->status === 'active' && $user->email_verified_at === null) {
            try {
                $metadata = $otp->sendEmail($user->email);
            } catch (OtpDeliveryException $exception) {
                return $this->deliveryUnavailable($exception, 'email');
            }
        }

        return response()->json(array_merge([
            'message' => 'If that email can be verified, a code has been sent.',
        ], $metadata));
    }

    public function verifyEmail(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! $otp->verifyEmail($data['email'], $data['code'])) {
            return $this->invalidCodeResponse();
        }

        if ($user->status !== 'active') {
            return $this->inactiveAccountResponse();
        }

        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        return response()->json($this->authPayload($request, $user));
    }

    public function login(Request $request, IdentityNormalizer $normalizer): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $login = str_contains($data['login'], '@')
            ? $normalizer->email($data['login'])
            : $normalizer->phone($data['login']);

        $user = User::query()
            ->where('email', $login)
            ->orWhere('phone', $login)
            ->first();
        $storedHash = $user && is_string($user->password)
            ? $user->password
            : self::DUMMY_PASSWORD_HASH;
        $passwordIsValid = Hash::check($data['password'], $storedHash);

        if (! $user || ! $passwordIsValid || ! is_string($user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
                'error_code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        if ($user->status !== 'active') {
            return $this->inactiveAccountResponse();
        }

        if ($user->email !== null && $user->email_verified_at === null) {
            return response()->json([
                'message' => 'Verify your email address before signing in with a password.',
                'error_code' => 'EMAIL_VERIFICATION_REQUIRED',
            ], 403);
        }

        if (! $user->hasVerifiedIdentity()) {
            return response()->json([
                'message' => 'Verify your phone number before signing in.',
                'error_code' => 'IDENTITY_VERIFICATION_REQUIRED',
            ], 403);
        }

        $changes = ['last_login_at' => now()];

        if (Hash::needsRehash($user->password)) {
            $changes['password'] = Hash::make($data['password']);
        }

        $user->forceFill($changes)->save();

        return response()->json($this->authPayload($request, $user));
    }

    public function otpRequest(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['phone' => $normalizer->phone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'channel' => ['sometimes', 'in:sms,whatsapp'],
        ]);

        try {
            $metadata = $otp->send($data['phone'], $data['channel'] ?? 'sms');
        } catch (OtpDeliveryException $exception) {
            return $this->deliveryUnavailable($exception, $data['channel'] ?? 'sms');
        }

        return response()->json(array_merge(['message' => 'OTP sent.'], $metadata));
    }

    public function otpVerify(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['phone' => $normalizer->phone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'name' => ['sometimes', 'string', 'max:150'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'accept_terms' => ['sometimes', 'boolean'],
        ]);

        if (! $otp->verify($data['phone'], $data['code'])) {
            return $this->invalidCodeResponse();
        }

        $user = DB::transaction(function () use ($data): User {
            $user = User::firstOrCreate(
                ['phone' => $data['phone']],
                ['name' => $data['name'] ?? 'Guest', 'role' => 'customer', 'locale' => 'ar'],
            );

            if ($user->wasRecentlyCreated && ($data['accept_terms'] ?? false)) {
                // Phone sign-up shows "by continuing you agree" next to the send button.
                $user->forceFill([
                    'terms_accepted_at' => now(),
                    'terms_version' => config('legal.version'),
                ]);
            }

            if ($user->status === 'active') {
                $user->forceFill([
                    'phone_verified_at' => $user->phone_verified_at ?? now(),
                    'last_login_at' => now(),
                ]);
            }

            if ($user->isDirty()) {
                $user->save();
            }

            return $user;
        });

        if ($user->status !== 'active') {
            return $this->inactiveAccountResponse();
        }

        return response()->json($this->authPayload($request, $user));
    }

    public function forgotPassword(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $user = User::query()
            ->where('email', $data['email'])
            ->where('status', 'active')
            ->first();
        $metadata = $this->genericOtpMetadata();

        if ($user) {
            try {
                $metadata = $otp->sendPasswordReset($user->email);
            } catch (OtpDeliveryException $exception) {
                return $this->deliveryUnavailable($exception, 'email');
            }
        }

        return response()->json(array_merge([
            'message' => 'If an active account exists for that email, a reset code has been sent.',
        ], $metadata));
    }

    public function resetPassword(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $user = User::query()
            ->where('email', $data['email'])
            ->where('status', 'active')
            ->first();

        if (! $user || ! $otp->verifyPasswordReset($data['email'], $data['code'])) {
            return $this->invalidCodeResponse();
        }

        DB::transaction(function () use ($user, $data): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $lockedUser->forceFill([
                'password' => $data['password'],
                'email_verified_at' => $lockedUser->email_verified_at ?? now(),
                'auth_version' => $lockedUser->auth_version + 1,
            ])->save();
            $lockedUser->tokens()->delete();
        });

        return response()->json(['message' => 'Your password has been reset. Sign in again on your devices.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userData($request, $request->user())]);
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function authPayload(Request $request, User $user): array
    {
        $issuedToken = $this->issueToken($user, $request->input('device_name'));

        return [
            'data' => $this->userData($request, $user->fresh()),
            'token' => $issuedToken['plain_text_token'],
            'token_expires_at' => $issuedToken['expires_at'],
        ];
    }

    private function issueToken(User $user, ?string $deviceName): array
    {
        return DB::transaction(function () use ($user, $deviceName): array {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $now = now();
            $user->tokens()
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $now)
                ->delete();

            $maxTokens = max(1, (int) config('sanctum.max_tokens_per_user', 5));
            $tokensToRemove = max(0, $user->tokens()->count() - $maxTokens + 1);

            if ($tokensToRemove > 0) {
                $tokenIds = $user->tokens()
                    ->oldest('created_at')
                    ->limit($tokensToRemove)
                    ->pluck('id');
                $user->tokens()->whereKey($tokenIds)->delete();
            }

            $expirationMinutes = max(1, (int) config('sanctum.expiration', 10080));
            $expiresAt = $now->copy()->addMinutes($expirationMinutes);
            $safeDeviceName = Str::limit(
                trim((string) preg_replace('/[^\pL\pN ._\-]/u', '', $deviceName ?: 'device')),
                60,
                '',
            ) ?: 'device';
            $token = $user->createToken(
                'api:'.$safeDeviceName,
                ['api', 'role:'.$user->role],
                $expiresAt,
            );

            return [
                'plain_text_token' => $token->plainTextToken,
                'expires_at' => $expiresAt->toISOString(),
            ];
        });
    }

    private function userData(Request $request, User $user): array
    {
        return AuthUserResource::make($user)->resolve($request);
    }

    private function genericOtpMetadata(): array
    {
        return [
            'expires_in' => max(60, (int) config('auth_security.otp.ttl_seconds', 300)),
            'resend_after' => max(1, (int) config('auth_security.otp.cooldown_seconds', 60)),
        ];
    }

    private function invalidCodeResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Invalid or expired code.',
            'error_code' => 'OTP_INVALID',
        ], 422);
    }

    private function inactiveAccountResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'This account is not active.',
            'error_code' => 'ACCOUNT_INACTIVE',
        ], 403);
    }

    private function deliveryUnavailable(OtpDeliveryException $exception, string $channel): JsonResponse
    {
        $cause = $exception->getPrevious() ?? $exception;
        Log::warning('Authentication code delivery failed.', [
            'channel' => $channel,
            'provider_error' => $cause::class,
        ]);

        return response()->json([
            'message' => 'We could not deliver the authentication code. Please try again later.',
            'error_code' => 'OTP_DELIVERY_UNAVAILABLE',
        ], 503);
    }
}
