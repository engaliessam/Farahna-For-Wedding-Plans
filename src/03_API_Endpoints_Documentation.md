---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 3 of 7 · REST API Endpoints Documentation · Laravel 12 + Sanctum · API v1"
---

# 1. API conventions

| Concern | Standard |
|---|---|
| Base URL | `https://api.farahna.eg/api/v1` |
| Format | JSON only; `Content-Type: application/json`, `Accept: application/json` |
| Versioning | URI prefix `/api/v1`; breaking changes → `/api/v2` |
| Auth | **Laravel Sanctum** — Bearer personal-access tokens for mobile/third-party; SPA cookie session for the Vue web app |
| Locale | `Accept-Language: ar` or `en` (default `ar`) controls localised labels/validation messages |
| Timezone | All timestamps ISO-8601 UTC (`2026-06-15T14:30:00Z`); event dates are calendar `DATE` |
| Currency | EGP; money returned as decimal strings (`"45000.00"`) with `currency` field |
| Rate limiting | Public 60 req/min/IP; authenticated 120 req/min/user; OTP 5 req/min/phone. Headers: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `Retry-After` |
| Idempotency | Mutating POSTs accept optional `Idempotency-Key` header |

## 1.1 Authentication header

```http
Authorization: Bearer 9|aBcD...token...
Accept: application/json
Accept-Language: en
```

## 1.2 Standard pagination

List endpoints return Laravel-style pagination:

```json
{
  "data": [ /* resources */ ],
  "links": { "first": "...?page=1", "last": "...?page=8", "prev": null, "next": "...?page=2" },
  "meta": { "current_page": 1, "from": 1, "to": 20, "per_page": 20, "total": 152, "last_page": 8 }
}
```

Controls (query params): `page` (default 1), `per_page` (default 20, max 50).

## 1.3 Filtering & sorting

- **Filtering:** resource-specific query params (documented per endpoint), e.g. `?area_id=12&capacity_min=200&setting_type=garden&available_on=2026-11-14`.
- **Sorting:** `?sort=` with whitelisted keys; prefix `-` for descending, e.g. `?sort=-rating`, `?sort=price`. Allowed: `recommended` (default), `distance`, `rating`, `price`, `newest`.
- **Field selection / includes:** `?include=media,packages,reviews` to embed relations (capped).
- **Search:** `?q=` full-text on name/description.

## 1.4 Standard error format

All errors share this envelope (HTTP status set appropriately):

```json
{
  "message": "The given data was invalid.",
  "error_code": "VALIDATION_ERROR",
  "errors": {
    "event_date": ["The event date must be a date after today."],
    "guest_count": ["The guest count must be at least 1."]
  }
}
```

## 1.5 Status codes

| Code | Meaning |
|---|---|
| 200 / 201 / 204 | OK / Created / No Content |
| 400 | Malformed request |
| 401 | Unauthenticated (missing/invalid token) |
| 403 | Authenticated but not authorised (wrong role/owner) |
| 404 | Resource not found |
| 409 | Conflict (e.g. date already booked, duplicate review) |
| 422 | Validation error (`errors` map populated) |
| 429 | Rate limited |
| 500 | Server error (no internals leaked) |

## 1.6 Resource map

| Group | Base path | Auth |
|---|---|---|
| Auth | `/auth/*` | public / token |
| Geography | `/geo/*` | public |
| Categories | `/categories` | public |
| Discovery | `/vendors`, `/venues`, `/makeup-artists`, `/photographers`, `/dress-stores` | public |
| Favourites | `/favorites` | customer |
| Inquiries | `/inquiries` | customer / vendor |
| Bookings | `/bookings` | customer / vendor |
| Reviews | `/vendors/{id}/reviews` | public read / customer write |
| Vendor console | `/vendor/*` | vendor |
| Admin/PR | `/admin/*` | admin, pr_agent |

---

# 2. Authentication

### POST `/auth/register`
Public. Creates a customer account.

```json
// Request
{ "name": "Mariam Hassan", "email": "mariam@example.com",
  "phone": "+201001234567", "password": "Secret123!", "locale": "ar" }
```
```json
// 201 Created
{ "data": { "id": 501, "name": "Mariam Hassan", "role": "customer",
  "phone_verified": false }, "token": "9|aBcD..." }
```
Errors: 422 (email/phone taken, weak password).

### POST `/auth/otp/request`
Public. Sends a one-time code via SMS/WhatsApp.

```json
// Request
{ "phone": "+201001234567", "channel": "whatsapp" }
```
```json
// 200 OK
{ "message": "OTP sent.", "expires_in": 300, "resend_after": 60 }
```
Errors: 429 (rate limit), 422 (invalid phone).

### POST `/auth/otp/verify`
Public. Verifies code, returns token (logs in or completes signup).

```json
// Request
{ "phone": "+201001234567", "code": "418204" }
```
```json
// 200 OK
{ "data": { "id": 501, "phone_verified": true }, "token": "9|aBcD..." }
```
Errors: 422 (wrong code), 410 (expired).

### POST `/auth/login`
Public. Email/phone + password.

```json
{ "login": "mariam@example.com", "password": "Secret123!" }
```
```json
// 200 OK
{ "data": { "id": 501, "name": "Mariam Hassan", "role": "customer" }, "token": "9|aBcD..." }
```
Errors: 401 (bad credentials), 403 (suspended).

### GET `/auth/me` · POST `/auth/logout`
Token required. `me` returns the current user; `logout` revokes the current token (204).

---

# 3. Geography & categories (public)

### GET `/geo/governorates`
Returns governorates (e.g. Cairo, Giza, Alexandria, Matrouh).

### GET `/geo/cities?governorate_id=1` · GET `/geo/areas?city_id=3&q=new`
Cascading lookups for filters/autocomplete.

```json
// GET /geo/areas?city_id=3
{ "data": [
  { "id": 12, "name": "New Cairo — Fifth Settlement", "name_ar": "التجمع الخامس", "lat": 30.0074, "lng": 31.4913 },
  { "id": 15, "name": "Sheikh Zayed", "name_ar": "الشيخ زايد", "lat": 30.0411, "lng": 30.9760 }
] }
```

### GET `/categories`
The four categories with counts.

```json
{ "data": [
  { "slug": "hall", "name": "Wedding Halls", "name_ar": "قاعات أفراح", "vendors_count": 86 },
  { "slug": "makeup", "name": "Makeup Artists", "name_ar": "خبراء مكياج", "vendors_count": 142 },
  { "slug": "photography", "name": "Photographers", "name_ar": "مصورون", "vendors_count": 119 },
  { "slug": "dress", "name": "Dress Stores", "name_ar": "محلات فساتين", "vendors_count": 64 }
] }
```

---

# 4. Discovery (public)

## 4.1 GET `/vendors` — unified search
Primary discovery endpoint across all categories.

**Query params:** `category` (hall|makeup|photography|dress), `area_id`, `governorate_id`, `lat`+`lng`+`radius_km` (proximity), `q`, `price_min`, `price_max`, `rating_min`, `verified` (bool), `featured` (bool), `available_on` (date), `sort`, `include`, `page`, `per_page`.

```http
GET /api/v1/vendors?category=photography&area_id=12&price_max=60000&rating_min=4&sort=-rating&include=media
```
```json
// 200 OK
{
  "data": [
    {
      "id": 311, "type": "photography", "business_name": "Lumière Studio",
      "slug": "lumiere-studio", "area": "New Cairo — Fifth Settlement",
      "rating": 4.8, "reviews_count": 57, "is_verified": true, "is_featured": true,
      "price_from": "25000.00", "price_to": "85000.00", "currency": "EGP",
      "cover_image_url": "https://cdn.farahna.eg/v/311/cover.jpg",
      "highlights": ["Cinematic", "Drone", "Same-day edit"],
      "distance_km": 3.2,
      "media": [ { "id": 9001, "url": "https://cdn.farahna.eg/v/311/1.jpg", "type": "image" } ]
    }
  ],
  "meta": { "current_page": 1, "per_page": 20, "total": 23, "last_page": 2 }
}
```

## 4.2 Category-scoped aliases
Convenience endpoints (same engine, category locked, category-specific filters):

| Endpoint | Extra filters |
|---|---|
| GET `/venues` | `capacity_min`, `capacity_max`, `setting_type`, `indoor`, `outdoor`, `daytime`, `evening`, `parking`, `catering_type`, `serves_alcohol`, `available_on` |
| GET `/makeup-artists` | `service` (bridal/engagement/henna), `home_service`, `experience_min` |
| GET `/photographers` | `style` (classic/cinematic/documentary), `video`, `drone`, `album` |
| GET `/dress-stores` | `mode` (rent/buy), `size`, `alterations`, `designer` |

```http
GET /api/v1/venues?area_id=23&capacity_min=300&setting_type=beachfront&evening=true&available_on=2026-09-12&sort=price
```

## 4.3 GET `/vendors/{slug}` — profile detail
Returns the full vendor with category-specific payload. `include` may add `media,packages,services,reviews,availability` (venues also `venue,fnb`).

```json
// 200 OK — a wedding hall
{
  "data": {
    "id": 110, "type": "hall", "business_name": "Marassi Beach Venue",
    "slug": "marassi-beach-venue", "tagline": "Beachfront weddings on the North Coast",
    "description": "...", "rating": 4.7, "reviews_count": 41,
    "is_verified": true, "is_featured": true,
    "area": "Sahel — Marassi", "governorate": "Matrouh",
    "address_line": "Marassi, Sidi Abdel Rahman", "lat": 30.9712, "lng": 28.7160,
    "phone": "+20453200111", "whatsapp": "+201007654321", "instagram": "marassivenue",
    "price_from": "180000.00", "price_to": "650000.00", "currency": "EGP",
    "venue": {
      "total_area_sqm": 1800, "indoor_area_sqm": 600, "outdoor_area_sqm": 1200,
      "seated_capacity": 450, "standing_capacity": 700, "min_capacity": 150,
      "setting_type": "beachfront", "has_outdoor": true,
      "daytime_available": true, "evening_available": true,
      "availability_status": "limited",
      "chairs_count": 500, "tables_count": 60, "furniture_style": "Chiavari white",
      "lighting_options": ["chandelier", "uplighting", "led_dancefloor", "fairy_lights"],
      "has_stage": true, "has_sound_system": true, "has_bridal_suite": true,
      "air_conditioned": true, "generator_backup": true,
      "parking_capacity": 200, "valet_parking": true,
      "catering_type": "in_house", "serves_alcohol": false
    },
    "fnb": [
      { "id": 51, "name": "Silver Buffet", "type": "buffet", "price_per_person": "950.00", "min_persons": 150 },
      { "id": 52, "name": "Gold Plated", "type": "plated", "price_per_person": "1450.00", "min_persons": 100 }
    ],
    "packages": [
      { "id": 71, "name": "Evening Beachfront", "tier_level": 2, "price": "320000.00",
        "price_type": "fixed", "time_slot": "evening", "day_type": "weekend",
        "capacity_included": 300, "inclusions": ["Venue 6h", "Stage & lighting", "Bridal suite"] }
    ],
    "amenities": [ { "name": "Wheelchair access", "group": "accessibility" } ],
    "media": [ /* gallery */ ]
  }
}
```
Errors: 404 (unknown slug / unpublished).

## 4.4 Sub-resources of a vendor

| Endpoint | Description |
|---|---|
| GET `/vendors/{id}/media?type=image&tag=bridal` | Paginated gallery |
| GET `/vendors/{id}/packages` | Reservation tiers / bundles |
| GET `/vendors/{id}/services` | Atomic service offerings |
| GET `/vendors/{id}/availability?from=2026-09-01&to=2026-09-30` | Calendar slots |
| GET `/vendors/{id}/reviews?sort=-helpful&rating=5` | Reviews (paginated) |

```json
// GET /vendors/110/availability?from=2026-09-10&to=2026-09-13
{ "data": [
  { "date": "2026-09-10", "slots": { "daytime": "available", "evening": "booked" } },
  { "date": "2026-09-11", "slots": { "daytime": "available", "evening": "available", "price_override": "360000.00" } },
  { "date": "2026-09-12", "slots": { "daytime": "blocked", "evening": "held" } }
] }
```

---

# 5. Favourites (customer)

| Endpoint | Description |
|---|---|
| GET `/favorites` | List my saved vendors (paginated, `?category=`) |
| POST `/favorites` | Body `{ "vendor_id": 311 }` → 201; 409 if already saved |
| DELETE `/favorites/{vendor_id}` | 204 |

---

# 6. Inquiries

### POST `/inquiries`
Customer (auth + verified phone required). Creates a lead.

```json
// Request
{
  "vendor_id": 110, "package_id": 71,
  "event_type": "wedding", "event_date": "2026-11-14", "time_slot": "evening",
  "guest_count": 300, "budget_min": "250000.00", "budget_max": "350000.00",
  "message": "Looking for a beachfront evening wedding for ~300 guests.",
  "contact_phone": "+201001234567"
}
```
```json
// 201 Created
{ "data": { "id": 9012, "reference": "INQ-2026-09012", "status": "new",
  "vendor": { "id": 110, "business_name": "Marassi Beach Venue" },
  "event_date": "2026-11-14", "created_at": "2026-06-15T14:30:00Z" } }
```
Errors: 403 (phone unverified), 409 (date already fully booked — includes `nearest_available`), 422.

### GET `/inquiries` · GET `/inquiries/{id}`
Customer sees own; vendor sees inquiries for their listings (role-scoped). `?status=` filter.

---

# 7. Bookings

### POST `/bookings`
Created when a vendor accepts/quotes an inquiry and the customer confirms (or admin confirms). Auth required.

```json
// Request
{ "inquiry_id": 9012, "package_id": 71, "event_date": "2026-11-14",
  "time_slot": "evening", "guest_count": 300, "total_amount": "320000.00",
  "deposit_amount": "64000.00" }
```
```json
// 201 Created
{ "data": { "id": 4501, "reference": "BKG-2026-04501", "status": "pending",
  "payment_status": "unpaid", "total_amount": "320000.00", "currency": "EGP",
  "commission_rate": "3.00", "commission_amount": "9600.00",
  "event_date": "2026-11-14" } }
```

| Endpoint | Description |
|---|---|
| GET `/bookings?status=upcoming` | My bookings (customer) / listing bookings (vendor) |
| GET `/bookings/{id}` | Detail incl. status timeline |
| PATCH `/bookings/{id}/confirm` | Vendor/admin confirms → `confirmed` |
| PATCH `/bookings/{id}/cancel` | Body `{ "reason": "..." }`; applies cancellation policy → 409 if non-cancellable |

---

# 8. Reviews

### POST `/vendors/{id}/reviews`
Customer with a completed booking. One review per booking.

```json
// Request
{ "booking_id": 4501, "rating": 5, "rating_service": 5, "rating_value": 4,
  "rating_quality": 5, "title": "Dream beach wedding",
  "comment": "The team was flawless and the sunset setup was stunning." }
```
```json
// 201 Created
{ "data": { "id": 7701, "rating": 5, "is_verified": true, "is_published": true,
  "created_at": "2026-12-01T10:00:00Z" } }
```
Errors: 409 (already reviewed), 403 (no completed booking).

### POST `/vendor/reviews/{id}/reply`
Vendor replies to a review on their listing. Body `{ "response": "Thank you!" }`.

---

# 9. Vendor console (`/vendor/*`, role = vendor)

All require an authenticated vendor who **owns** the resource (policy-enforced; 403 otherwise).

### GET `/vendor/overview`
Dashboard KPIs.

```json
{ "data": {
  "profile_views_30d": 1840, "inquiries_30d": 36, "conversion_rate": 0.22,
  "avg_rating": 4.7, "reviews_count": 41,
  "roi": { "threshold": "500000.00", "cumulative_revenue": "410000.00",
           "progress": 0.82, "commission_active": false },
  "pending_inquiries": 5
} }
```

### PUT `/vendor/profile`
Update business profile (category-aware payload; halls include the `venue` object with area/capacity/furniture/lighting/F&B policy). Validation mirrors Deliverable 2 constraints.

### Media, packages, services, availability — CRUD

| Endpoint | Method(s) | Notes |
|---|---|---|
| `/vendor/media` | GET, POST (upload), PATCH `/{id}` (reorder/cover/tag), DELETE `/{id}` | Multipart upload → CDN; returns moderation_status |
| `/vendor/packages` | GET, POST, PUT `/{id}`, DELETE `/{id}` | Reservation tiers/bundles |
| `/vendor/services` | GET, POST, PUT `/{id}`, DELETE `/{id}` | Atomic offerings |
| `/vendor/fnb` | GET, POST, PUT `/{id}`, DELETE `/{id}` | Halls only |
| `/vendor/availability` | GET, POST (bulk upsert), DELETE `/{id}` | Set/clear slots, price overrides |

```json
// POST /vendor/packages
{ "name": "Full-day Royal", "tier_level": 3, "price": "520000.00",
  "price_type": "fixed", "time_slot": "full_day", "day_type": "weekend",
  "capacity_included": 400, "inclusions": ["Venue 12h","Catering 400 pax","Lighting","Bridal suite"] }
```
```json
// POST /vendor/availability (bulk)
{ "slots": [
  { "date": "2026-10-02", "time_slot": "evening", "status": "blocked" },
  { "date": "2026-10-03", "time_slot": "evening", "status": "available", "price_override": "360000.00" }
] }
```

### GET `/vendor/inquiries` · PATCH `/vendor/inquiries/{id}`
Pipeline management. PATCH body `{ "status": "quoted", "quote_amount": "320000.00", "note": "..." }`.

### GET `/vendor/billing/commission`
Commission statements & ROI status.

```json
{ "data": {
  "agreement": { "commission_rate": "3.00", "roi_threshold": "500000.00",
                 "roi_reached": false, "cumulative_revenue": "410000.00" },
  "records": [ { "booking_reference": "BKG-2026-04501", "booking_amount": "320000.00",
                 "commission_amount": "9600.00", "is_billable": false, "status": "pending",
                 "billing_month": "2026-11" } ],
  "invoices": [] } }
```

---

# 10. Admin / PR console (`/admin/*`, roles = admin, pr_agent)

### GET `/admin/dashboard`
Platform KPIs: GMV, vendors by status/category, inquiries, conversion, commission accrued.

### Vendor onboarding (PR)

| Endpoint | Description |
|---|---|
| GET `/admin/vendors?status=pending` | Onboarding queue |
| POST `/admin/vendors` | Create vendor + owner account during onboarding |
| GET `/admin/vendors/{id}` | Full record incl. status log |
| PATCH `/admin/vendors/{id}/approve` | → status `active`, set `published_at`; body may set `commission_agreement` |
| PATCH `/admin/vendors/{id}/reject` | Body `{ "reason": "..." }` → `rejected` |
| PATCH `/admin/vendors/{id}/feature` | Toggle `is_featured` |
| PATCH `/admin/vendors/{id}/suspend` | → `suspended` |

```json
// PATCH /admin/vendors/110/approve
{ "commission_rate": "3.00", "roi_threshold": "500000.00",
  "roi_basis": "attributed_revenue", "verification_status": "verified" }
```
```json
// 200 OK
{ "data": { "id": 110, "status": "active", "published_at": "2026-06-15T15:00:00Z",
  "commission_agreement": { "roi_threshold": "500000.00", "roi_reached": false } } }
```

### Moderation, commission, campaigns, users, reports

| Endpoint | Description |
|---|---|
| GET `/admin/moderation/media?status=pending` · PATCH `/{id}` | Approve/reject media |
| GET `/admin/moderation/reviews` · PATCH `/{id}` | Publish/hide reviews |
| GET `/admin/commission/records?billing_month=2026-11&status=billable` | Billable commission |
| POST `/admin/commission/invoices/generate` | Body `{ "billing_month": "2026-11" }` → rolls billable records into invoices |
| PATCH `/admin/commission/invoices/{id}` | `{ "status": "paid" }` |
| GET/POST/PATCH `/admin/campaigns` | Marketing campaigns CRUD + assign owner |
| GET `/admin/users?role=customer&q=` | User management |
| GET `/admin/reports/{revenue|vendors|demand}?from=&to=&format=csv` | Exports |

```json
// POST /admin/commission/invoices/generate
{ "billing_month": "2026-11" }
```
```json
// 200 OK
{ "data": { "generated": 12, "total_commission": "184500.00",
  "invoices": [ { "id": 7, "vendor_id": 110, "reference": "CINV-2026-11-0007",
    "total_commission": "9600.00", "status": "issued" } ] } }
```

---

# 11. Webhooks & integrations (MVP-light)

- **Payment** (deposit collection — Paymob/Fawry for Egypt): inbound webhook `POST /webhooks/payments` updates `bookings.payment_status`; signature-verified.
- **WhatsApp**: outbound notification on new inquiry (no inbound webhook in MVP).

# 12. Security notes

- All `/vendor/*` and `/admin/*` routes behind `auth:sanctum` + role middleware + per-resource policies (ownership).
- Input validated via Form Requests (rules mirror Deliverable 2); output via API Resources (no model leakage).
- CORS limited to the web app origin; SPA uses Sanctum cookie + CSRF; mobile uses Bearer tokens.
- Rate limiting per §1; OTP and login throttled; uploads virus/type-checked and size-capped.
- PII (phone/email) never returned on public endpoints; vendor contact shown only after an inquiry where business rules require.

---

*End of Deliverable 3.*
