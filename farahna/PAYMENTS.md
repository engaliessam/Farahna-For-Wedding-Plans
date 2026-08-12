# Payments (Paymob) — deposit & full payment on bookings

Customers pay a **deposit** (default 20% of total) or the **full amount** against a
booking. Built on **Paymob Accept** (cards + Vodafone/Orange wallets + InstaPay via
the unified checkout). Works in **test mode** with no keys, so the
booking → pay → confirmed flow is fully demonstrable today.

## Flow

```
Booking (pending)
   └─ POST /api/v1/bookings/{id}/pay   { type: deposit|full }
        ├─ keys set  → returns { mode:'redirect', url }  → open Paymob iframe
        │                Paymob → POST /api/v1/payments/webhook/paymob (HMAC-verified)
        └─ no keys   → returns { mode:'test', payment_id }
                         → POST /api/v1/payments/{payment}/test-confirm  (dev/sandbox)
   └─ settled: deposit → booking.payment_status=partial, status=deposit_paid
               full    → booking.payment_status=paid,    status=confirmed
```

The vendor then marks the booking **completed** after the event, which fires the
commission/ROI engine (see the booking loop).

## Setup

1. Apply the new tables:
   ```bash
   php artisan migrate      # creates `payments` (+ `events` if not yet run)
   ```
2. **Test mode (default):** leave the Paymob vars blank. On the customer's
   Bookings tab, "Pay deposit" settles instantly via `test-confirm`.
3. **Go live:** in a Paymob account, grab the API key, an Online-Card
   integration id, an iframe id, and the HMAC secret, then set in `.env`:
   ```env
   PAYMOB_API_KEY=...
   PAYMOB_INTEGRATION_ID=...
   PAYMOB_IFRAME_ID=...
   PAYMOB_HMAC=...
   ```
   `php artisan config:clear`. Now "Pay deposit" redirects to the Paymob iframe,
   and Paymob calls the webhook to confirm.
4. **Webhook:** in the Paymob dashboard set the Transaction Processed callback to
   `https://YOUR_DOMAIN/api/v1/payments/webhook/paymob`. The handler verifies the
   SHA-512 HMAC before settling.

## Notes & next steps

- **Security:** the webhook is HMAC-verified; `test-confirm` is restricted to the
  booking owner and only works for `provider=test` or when `APP_ENV=local`.
- Amounts are sent to Paymob in **piasters** (cents). Currency EGP.
- **Refunds** and **Fawry** (reference-code/cash) are natural follow-ups — the
  `payments` table and settle logic already model provider + status to support them.
- Commission is attributed on booking **completion**, independent of payment, so
  the ROI engine works whether couples pay deposit-only or in full.
