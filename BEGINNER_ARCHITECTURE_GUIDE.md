# Farahna beginner architecture guide

## What kind of system is this?

Farahna is a **bilingual WeddingTech transaction marketplace**. Couples discover and book wedding vendors; vendors receive leads and manage their catalogue and calendar; Farahna protects the transaction and earns subscription, promotion, or commission revenue.

A precise one-line description is:

> Farahna is a two-sided B2C wedding-services marketplace with a B2B vendor SaaS layer and embedded payment, refund, commission, payout, and dispute workflows.

It is not primarily a fintech product. Finance supports the wedding-booking product, so **fintech-enabled marketplace** or **marketplace with embedded payments** is more accurate.

It is also not an ERP. ERP means **enterprise resource planning**: a broad internal system joining accounting, procurement, stock, HR/payroll, manufacturing, and other company resources. Farahna has some ERP-like operational tools—calendar, leads, billing, support, and reports—but not that broad scope. “ERB” is usually a typo for ERP.

## The four moving parts of a web application

```text
Browser / Vue SPA
      │ HTTPS request and JSON response
      ▼
Laravel routes → middleware → validation → controller/service
      │
      ▼
PostgreSQL database       Redis queue/cache       external providers
                                               (Paymob, WhatsApp, mail)
```

1. The **browser** renders HTML/CSS and runs JavaScript. Vue turns server data into interactive screens.
2. **HTTP** is the request/response protocol. A request has a method, URL, headers, and sometimes a body. A response has a status code, headers, and a body.
3. **Laravel** is the backend. It authenticates the caller, validates input, enforces business rules, reads or writes data, and returns JSON.
4. **PostgreSQL** persists facts. Redis holds temporary/cache/queue data. Provider APIs do work outside Farahna, such as collecting a payment or sending a message.

Common HTTP methods in this project:

- `GET` reads data and should not change business state.
- `POST` creates a resource or starts an action.
- `PATCH` changes selected fields or performs a state transition.
- `PUT` replaces the editable representation of a resource.
- `DELETE` removes or archives a resource.

Important response codes:

- `200` success; `201` created; `204` success with no body.
- `401` no valid authentication; `403` authenticated but not allowed.
- `404` not found, also used to conceal another account's object.
- `409` the request conflicts with current business state.
- `422` input is structurally valid JSON but fails validation.
- `429` rate limit reached; `500` is an unexpected server defect.

## How one Laravel request travels

For `POST /api/v1/inquiries`, the path is:

1. `routes/api.php` matches the method and URL.
2. Sanctum identifies the token owner.
3. account, verification, role, and throttle middleware reject callers that should not reach the action.
4. `StoreInquiryRequest` normalizes and validates the input.
5. `InquiryController` calls the calendar and database rules.
6. Eloquent creates the `inquiries` row inside a transaction.
7. A safe API Resource selects response fields.
8. An after-commit queue job notifies the vendor without keeping the database transaction open.
9. Vue receives JSON, updates reactive state, and renders the result.

This separation matters: routes describe access, requests validate input, services own complex business rules, models describe persistence and relationships, and resources define the public JSON contract.

## Database fundamentals using Farahna

A relational database contains **tables**. A table contains **rows**, and every column represents one fact with a defined type.

- A **primary key** such as `vendors.id` uniquely identifies a row.
- A **foreign key** such as `vendors.area_id` points to another table and prevents orphaned references.
- A **unique constraint** prevents duplicates, for example one quote per inquiry.
- An **index** is an extra lookup structure. It makes common filters and sorts faster but costs storage and write work.
- A **transaction** groups writes so they all commit or all roll back.
- `lockForUpdate()` is a pessimistic row lock. It makes competing transactions wait, preventing two customers from reserving the same inventory at the same moment.
- A **snapshot** copies accepted terms into a booking. Changing a package later must not rewrite the historical agreement.
- **Idempotency** means retrying the same request does not create a second lead, payment, message, or financial entry.

Core relationships:

```text
governorate 1 ── * city 1 ── * area 1 ── * vendor
user        1 ── * inquiry * ── 1 vendor
inquiry     1 ── 1 quote 1 ── * quote_version
quote_version 1 ── 1 availability_hold 1 ── 1 booking
booking     1 ── * payment 1 ── * payment_refund
booking     1 ── * dispute 1 ── * dispute_evidence
booking     1 ── 1 conversation 1 ── * message
vendor      1 ── * package / service / media / availability_slot
```

“One-to-many” means one vendor can own many packages. “Many-to-many” uses a pivot table, such as package services or venue amenities. Polymorphic media can belong to different model types; that flexibility means application cleanup and authorization must be especially careful because the database cannot provide a normal foreign key to every possible parent table.

## Feature map

### Identity and authorization

- Registration, email verification, password login/reset, and Egyptian phone OTP.
- Sanctum tokens have expiry and abilities; logout revokes the server token.
- Middleware checks active account, verified identity, role, and capabilities.
- API Resources prevent password hashes, remember tokens, provider references, and internal columns from becoming JSON accidentally.

Security idea: authentication asks “who are you?” Authorization asks “may this user perform this action on this exact object?” Both checks are required.

### Discovery and geography

- Categories, governorates, cities, areas, text search, filters, sorting, pagination, distance, and date availability.
- Only active, published vendors in the active Mansoura hierarchy are public.
- Sponsored ranking is placement-aware and visibly labelled.
- Public media is explicitly approved and projected through a safe resource.

Performance idea: eager loading avoids N+1 queries; pagination bounds response size; indexes help stable filters. Distance filtering uses bound portable arithmetic so SQLite tests and PostgreSQL deployments agree.

### Vendor profile and catalogue

- Vendor-owned profile editing, packages, services, media upload, cover selection, and archival.
- Public and owner resources are different. Contact details, storage paths, notes, and moderation state do not belong in a public vendor response.
- Uploads are private and pending by default. A moderator must preview and approve them.

### Inquiry, quote, hold, and booking

This is the marketplace's central state machine:

```text
inquiry:new → quote:sent → quote:accepted
                          │
                          ▼
                 temporary availability hold
                          │
             protected payment succeeds
                          ▼
          booking:deposit_paid / confirmed → completed
```

- Inquiry targets, package ownership, verified contact consent, schedule, and source are validated server-side.
- Quote versions are append-only snapshots; customers accept only the latest unexpired version.
- Acceptance locks vendor inventory and creates one hold and one pending booking.
- Cancellation, completion, and payment transitions use one locked workflow rather than scattered controller updates.
- Suspended vendors cannot create quotes, renew expired holds, or start new payments.

### Payments, refunds, ledger, and payouts

- The browser only starts payment. A signed Paymob webhook is the source of truth for real settlement.
- HMAC is verified before an event is persisted. Amount, currency, integration, order, and status are rechecked.
- A late or conflicting payment is recorded because real money arrived, but the booking is quarantined for reconciliation.
- Refund requests are durable before the provider call; the callback posts the final accounting entry once.
- Every financial ledger transaction has equal debits and credits.
- Vendor payout is blocked while a refund is pending, while a dispute is open, and until the post-event dispute window closes.

Never use floating-point numbers as an accounting source of truth in a mature finance system. This MVP validates decimal database values and minor units at provider boundaries; a later accounting service should consistently use integer minor units or a money value object.

### Vendor CRM calendar

- Vendor availability, blocked periods, private appointments, live holds, and confirmed reservations form one operational calendar.
- Owner payloads may contain notes and customer details; public availability uses a separate allowlist.
- Public availability loads conflicts in batches rather than performing several database queries for every displayed slot.

### Subscriptions and promotions

- Plans snapshot price and commission rate.
- A database entitlement prevents repeatedly claiming the same free trial.
- Promotion credits are reserved under a lock, restored on rejection, and only supported placements may be purchased.
- Expired trials and promotions are closed by scheduled tasks.

### Communication, support, and protected contact

- One conversation belongs to one eligible booking; message sequence and client UUID provide ordering and retry safety.
- Participant scoping prevents booking-object ID access by outsiders.
- Support responses use public-comment relations so internal staff notes never leak into requester lists.
- Contact reveal returns one requested channel and writes an audit record.
- WhatsApp and suspension email jobs are queued, encrypted, redacted in logs, retried with timeouts, and sent after database commit.

### Reviews, disputes, and moderation

- Only an eligible customer from a completed, paid booking can review once.
- Public scores include published, verified reviews only.
- Disputes are party-scoped, time-bounded, locked against duplicate active cases, and coordinated with refund/payout state.
- Evidence has uploader, checksum, size/type, private path, and scan status. Case locking reserves evidence metadata before object storage so concurrent uploads cannot bypass the cap.
- Admin and PR actions use explicit transition rules; high-risk finance and suspension operations remain admin-only and are audited.

## OWASP habits applied here

1. Deny access by default and check the exact object's owner inside the service, even when a route already checks a role.
2. Validate types, length, ranges, supported currencies, dates, nested payload size, and state transitions.
3. Use Eloquent/bound parameters, never concatenate user input into SQL.
4. Return explicit resource fields. Mass assignment protection does not protect response serialization.
5. Rate-limit costly or abusable actions: login/OTP, chat, support, payment starts, booking writes, evidence, media, and provider webhooks.
6. Keep secrets and personal data out of logs; log IDs, hashes, suffixes, and delivery states.
7. Store uploads outside the web root, generate filenames, validate type/size, force downloads where appropriate, scan before broad distribution, and never trust the original filename.
8. Use HTTPS, secure production secrets, short-lived credentials, queues, backups, monitoring, and least-privilege database/provider accounts.
9. Treat business-flow abuse as security: free-trial cycling, duplicate payments, double booking, early payout, unlimited SMS/storage, and bypassed quote acceptance are security defects even without SQL injection.

## How to study the project as a beginner

Use this order:

1. Trace `GET /api/v1/categories`: route → controller → query → JSON → Vue card.
2. Trace one authenticated read such as `GET /api/v1/auth/me`; inspect middleware and its Resource.
3. Trace inquiry creation and write down every rejected condition.
4. Draw the quote/hold/booking states before reading `QuoteWorkflow`.
5. Read a migration beside its Eloquent model. Identify primary, foreign, unique, and indexed columns.
6. Read one feature test before editing the implementation. A good test is an executable business rule.
7. Study payment settlement last; it combines authentication of external data, concurrency, accounting, and reconciliation.

For every endpoint, ask:

- Who may call it?
- Which object do they own?
- Which input is trusted, normalized, or derived by the server?
- What database invariant survives two simultaneous requests?
- What happens if the client retries after losing the response?
- What fields may this particular audience see?
- How many rows, queries, bytes, messages, or provider calls can one request cause?

## Running and checking the project

Backend:

```powershell
cd farahna
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan test --compact
vendor\bin\pint --test
```

Frontend:

```powershell
cd frontend
npm install
npm run lint
npm run build
npm run dev
```

The Docker path uses PostgreSQL 17, Redis, a worker, and a scheduler. Set `APP_KEY` and non-default credentials before `docker compose up --build`.

## What still needs real launch infrastructure

The repository can prove application rules, but code cannot prove that external accounts or operations exist. A launch still needs real Paymob sandbox/production credentials and webhook exercises, deliverable mail/WhatsApp/SMS accounts, a running queue worker and scheduler, malware scanning/transcoding/CDN for uploads, PostgreSQL concurrency tests in CI, monitoring and alerting, backup/restore drills, accessibility/RTL QA, and Egyptian legal/accounting approval of cancellation, dispute, tax, privacy, and payout policies.
