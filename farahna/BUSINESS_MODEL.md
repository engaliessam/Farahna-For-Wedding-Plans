# Farahna Mansoura Business Model

Farahna launches as a transaction marketplace serving vendors located in Mansoura only. Public geography endpoints, discovery, listing claims, profile updates, and vendor approval enforce `MARKETPLACE_CITY=mansoura`.

## Revenue model

| Plan | Monthly price | Booking commission | Promotion credits | Media limit |
|---|---:|---:|---:|---:|
| Starter | EGP 0 | 10% | 0 | 12 |
| Growth | EGP 999 | 7% | 1 | 40 |
| Pro | EGP 1,999 | 5% | 3 | 100 |

Couples pay no platform subscription or enquiry fee. The default protected deposit is 20%. A commission record becomes billable only after payment succeeds; the booking snapshots the commission, platform fee, vendor net payout, and payout availability date. Cancellation after payment moves the funds to `disputed` until a refund or support decision is recorded.

Public vendor responses never expose phone, WhatsApp, or email. A customer can unlock those details only after accepting a quote or making a protected payment. Every reveal records the customer, vendor, booking/inquiry, time, IP address, user agent, and an audit event.

Cash movements use immutable, idempotent, balanced ledger transactions across platform cash, platform revenue, and vendor payable accounts. A deposit creates only the payout balance funded by that deposit—not the unpaid booking balance. Refunds reverse vendor payable and/or platform revenue, while admin-only payout release is permitted only for completed, undisputed bookings.

Refunds are capped by the booking's snapshotted cancellation policy and remaining payment balance. Partial refunds reverse platform revenue and vendor payable proportionally. Test-provider refunds settle immediately; Paymob refunds are submitted against the original transaction ID and stay pending until a valid signed callback confirms settlement. Missing live credentials fail closed, and released payouts require a separate manual clawback process.

Users receive persistent in-app activity notifications for quotes, protected payments, chat messages, disputes, and refunds. The notification API is user-scoped, supports unread/type filters and bounded pagination, and provides individual or bulk read state. Retried messages and replayed payment events do not create duplicate lifecycle notifications.

Confirmed booking parties also have a participant-scoped messaging inbox. The server owns message sequence numbers, accepts idempotent client message IDs, tracks read cursors per participant, and exposes authoritative unread counts and latest-message previews. Notification links deep-link into the correct customer or vendor inbox.

The shared support center lets customers and vendors open scoped account, booking, payment, vendor, and safety tickets. Support staff can filter the queue, set priority and status, assign only support-authorized users, send customer-visible replies, and keep internal notes hidden from requesters. Ticket replies automatically move responsibility between `pending_staff` and `pending_customer`.

The resolution center gives customers and vendors a single ownership-scoped dispute history and gives admins a filtered financial queue. Each case displays the protected booking, paid and already-refunded amounts, refund activity, and immutable resolution notes. Admin decisions use the existing policy-limited refund and balanced-ledger workflow; payout release remains restricted to eligible completed bookings.

Verified reviews are unlocked only by completed protected bookings and consumed exactly once. Customers can submit overall and aspect ratings, vendors can post a public response only to their own published reviews, and admins can hide or republish reviews with a recorded customer-facing reason. Vendor rating averages and review counts are recalculated from published verified reviews after every submission or moderation decision.

Every vendor account includes a CRM calendar. Vendors publish or block dated daytime, evening, or full-day periods, apply optional time and price overrides, and manage private client appointments. The CRM overlays protected reservations and live quote holds without allowing vendors to edit those transactional records. Public vendor profiles expose only currently bookable periods; private client details and notes never leave the vendor console. Appointment, hold, booking, and blocked-period conflicts are checked again inside the quote-acceptance transaction.

Each accepted booking stores vendor and customer consent timestamps plus the exact cancellation-policy version. Either booking party may open one active dispute, optionally referencing vendor-scoped evidence. Admin resolution can approve a refund for gateway processing, release an eligible payout, or close with no financial action.

Paid plans begin with a bounded 14-day trial. Production recurring collection still requires a subscription-capable payment-provider agreement; booking deposits continue through the existing Paymob/test payment flow.

Promotions are always disclosed as `Sponsored`. Plan credits can cover a promotion; otherwise the default development price is EGP 150 per day. Admin approval is required before a promotion becomes active.

## Main APIs

- `GET /api/v1/marketplace/plans`
- `GET|POST /api/v1/vendor/billing/subscription`
- `GET|POST /api/v1/vendor/promotions`
- `PATCH /api/v1/admin/promotions/{promotion}/approve`
- `GET /api/v1/vendors` (Mansoura only; live sponsored listings rank first)
- `GET /api/v1/notifications`
- `GET /api/v1/notifications/unread-count`
- `PATCH /api/v1/notifications/{notification}/read`
- `PATCH /api/v1/notifications/read-all`
- `GET /api/v1/conversations`
- `GET|POST /api/v1/conversations/{conversation}/messages`
- `PATCH /api/v1/conversations/{conversation}/read`
- `GET|POST /api/v1/support/tickets`
- `GET|PATCH /api/v1/support/tickets/{supportTicket}`
- `POST /api/v1/support/tickets/{supportTicket}/comments`
- `GET /api/v1/disputes`
- `GET|POST /api/v1/bookings/{booking}/disputes`
- `PATCH /api/v1/admin/disputes/{bookingDispute}/resolve`
- `GET /api/v1/review-eligibilities`
- `POST /api/v1/vendors/{vendor}/reviews`
- `GET /api/v1/vendor/reviews`
- `PATCH /api/v1/vendor/reviews/{review}/respond`
- `GET /api/v1/admin/reviews`
- `PATCH /api/v1/admin/reviews/{review}/moderate`
- `GET /api/v1/vendors/{slug}/availability`
- `GET /api/v1/vendor/crm/calendar`
- `POST|PATCH|DELETE /api/v1/vendor/crm/availability`
- `POST|PATCH|DELETE /api/v1/vendor/crm/appointments`

## Development seed scenarios

Run `php artisan db:seed` or `docker compose exec app php artisan db:seed --force`.

All seeded accounts use `Password123!`:

| Role / scenario | Email |
|---|---|
| Admin | `admin@farahna.test` |
| Couple | `couple@farahna.test` |
| Starter venue, 10% commission | `venue@farahna.test` |
| Growth photographer, live sponsored result, 7% | `photo@farahna.test` |
| Pro makeup artist, completed protected booking, 5% | `makeup@farahna.test` |
| Out-of-market exclusion case | `outside@farahna.test` |

The seed also includes an expired promotion, protected deposit payments, tier-specific commission records, pending and released vendor payouts, availability, packages, and review eligibility after completion.

## Configuration

- `MARKETPLACE_CITY=mansoura`
- `MARKETPLACE_DEPOSIT_PERCENT=20`
- `MARKETPLACE_HOLD_MINUTES=20`
- `MARKETPLACE_PROMOTION_DAILY_PRICE=150`
