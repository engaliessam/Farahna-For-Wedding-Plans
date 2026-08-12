<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IdentityNormalizer;
use App\Services\OtpSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Auth via Laravel Sanctum (Deliverable 3 §2). OTP is phone-first (SMS/WhatsApp),
 * backed by App\Services\OtpSender.
 */
class AuthController extends Controller
{
    public function register(Request $request, OtpSender $otp, IdentityNormalizer $normalizer)
    {
        $request->merge([
            'email' => $normalizer->email($request->input('email')),
            'phone' => $normalizer->phone($request->input('phone')),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'locale' => ['sometimes', 'in:ar,en'],
            'role' => ['sometimes', 'in:customer,vendor'], // admin is never self-assignable
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'locale' => $data['locale'] ?? 'ar',
            'role' => $data['role'] ?? 'customer',
        ]);

        // Email verification: send a code; the account is activated on verify.
        $meta = $otp->sendEmail($user->email);

        return response()->json(array_merge([
            'data' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role, 'email' => $user->email],
            'needs_email_verification' => true,
            'message' => 'We sent a verification code to your email.',
        ], $meta), 201);
    }

    public function verifyEmail(Request $request, OtpSender $otp, IdentityNormalizer $normalizer)
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $otp->verifyEmail($data['email'], $data['code'])) {
            return response()->json(['message' => 'Invalid or expired code.', 'error_code' => 'OTP_INVALID'], 422);
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role, 'email' => $user->email, 'email_verified' => true],
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function login(Request $request, IdentityNormalizer $normalizer)
    {
        $data = $request->validate(['login' => ['required', 'string'], 'password' => ['required', 'string']]);
        $data['login'] = str_contains($data['login'], '@')
            ? $normalizer->email($data['login'])
            : $normalizer->phone($data['login']);

        $user = User::where('email', $data['login'])->orWhere('phone', $data['login'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.', 'error_code' => 'INVALID_CREDENTIALS'], 401);
        }
        abort_if($user->status === 'suspended', 403, 'This account is suspended.');

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role],
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function otpRequest(Request $request, OtpSender $otp, IdentityNormalizer $normalizer)
    {
        $request->merge(['phone' => $normalizer->phone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'channel' => ['sometimes', 'in:sms,whatsapp'],
        ]);

        $meta = $otp->send($data['phone'], $data['channel'] ?? 'sms');

        return response()->json(array_merge(['message' => 'OTP sent.'], $meta));
    }

    public function otpVerify(Request $request, OtpSender $otp, IdentityNormalizer $normalizer)
    {
        $request->merge(['phone' => $normalizer->phone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'size:6'],
            'name' => ['sometimes', 'string', 'max:150'],
        ]);

        if (! $otp->verify($data['phone'], $data['code'])) {
            return response()->json([
                'message' => 'Invalid or expired code.',
                'error_code' => 'OTP_INVALID',
            ], 422);
        }

        $user = User::firstOrCreate(
            ['phone' => $data['phone']],
            ['name' => $data['name'] ?? 'Guest', 'role' => 'customer', 'locale' => 'ar'],
        );
        abort_if($user->status === 'suspended', 403, 'This account is suspended.');
        $user->forceFill(['phone_verified_at' => now()])->save();

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role, 'phone_verified' => true],
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['data' => $request->user()]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
