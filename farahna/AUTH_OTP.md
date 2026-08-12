# Authentication & phone OTP

Auth uses **Laravel Sanctum** (bearer tokens). Three ways in:

| Method | Endpoint | Notes |
|--------|----------|-------|
| Register | `POST /api/v1/auth/register` | name + password required; email/phone optional; `role` may be `customer` or `vendor` (never `admin`). Returns a token. |
| Email/phone + password | `POST /api/v1/auth/login` | `login` = email **or** phone. Returns a token. |
| Phone OTP | `POST /api/v1/auth/otp/request` then `/auth/otp/verify` | passwordless; verifies the phone and returns a token. |
| Current user / logout | `GET /auth/me`, `POST /auth/logout` | require `Authorization: Bearer <token>`. |

## How OTP works

`App\Services\OtpSender` generates a 6-digit code, stores it **hashed in the cache** for 5 minutes (max 5 wrong attempts), and dispatches it:

- **No provider configured (dev):** the code is written to `storage/logs/laravel.log`, and — when `APP_ENV=local` — returned in the JSON as `dev_code` so you can test without a real phone. The frontend shows it on screen.
- **WhatsApp:** set `WHATSAPP_TOKEN` + `WHATSAPP_PHONE_ID` (Meta WhatsApp Cloud API).
- **SMS:** set `SMS_GATEWAY_KEY` (+ optional `SMS_GATEWAY_URL`) for your gateway.

Request throttling is already on the routes (5/min for request, 10/min for verify).

## Test it

1. Frontend: on the login page click **“Sign in with phone (OTP)”**, enter a phone, **Send code**. In dev the code appears on screen (and in the log); enter it to sign in.
2. API directly:
   ```bash
   curl -X POST http://localhost:8000/api/v1/auth/otp/request \
     -H "Content-Type: application/json" -d '{"phone":"+201001234567"}'
   # → {"message":"OTP sent.","expires_in":300,"resend_after":60,"dev_code":"123456"}

   curl -X POST http://localhost:8000/api/v1/auth/otp/verify \
     -H "Content-Type: application/json" -d '{"phone":"+201001234567","code":"123456"}'
   # → {"data":{...},"token":"..."}
   ```

If the API is offline, the frontend falls back to a demo OTP (`123456`) so the flow stays clickable.

## Production notes

- Remove the `dev_code` convenience by keeping `APP_ENV=production` (it's only returned when local).
- Cache-based OTP is fine for a single server; for multi-server use a shared cache (Redis) or a dedicated `otp_codes` table.
- Consider per-phone daily caps and an account-lockout policy on repeated failures.
