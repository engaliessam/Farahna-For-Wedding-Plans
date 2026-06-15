---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 5 of 7 · Test / Seed Data · Egypt market (EGP) · MySQL"
---

# 1. What's included

The companion file **`wedding_seed_data.sql`** populates every core entity in the Deliverable 2 schema with realistic, Egypt-specific data and deliberate QA edge cases. It is idempotent (clears the seeded tables first) and wrapped in a transaction.

| Entity | Rows | Coverage |
|---|---:|---|
| governorates / cities / areas | 4 / 4 / 12 | Cairo, Giza, Alexandria, Matrouh; areas incl. Zamalek, Maadi, Heliopolis, Nasr City, New Cairo (Fifth Settlement), Sheikh Zayed, 6th of October, Mohandessin, Smouha, Marassi/Marina (North Coast) |
| users | 21 | 1 admin, 1 PR agent, 5 customers, 14 vendor owners |
| vendor_categories | 4 | hall, makeup, photography, dress |
| vendors | 14 | **5 halls, 3 makeup, 3 photographers, 3 dress stores** |
| venues (hall detail) | 5 | beachfront, garden, Nile-view, indoor ballroom, hotel |
| amenities / venue_amenities | 8 / 21 | facilities, accessibility, services, tech |
| food_beverage_packages | 8 | buffet, plated, cocktail, soft-drinks-only |
| services | 20 | category-specific offerings with EGP pricing |
| packages | 18 | hall reservation tiers + service bundles |
| package_services | 11 | bundle composition |
| media | 9 | images + videos (one pending moderation) |
| availability_slots | 10 | available / booked / blocked / held + price overrides |
| inquiries | 8 | all statuses (new → converted, declined, closed) |
| bookings | 6 | confirmed, deposit_paid, completed, cancelled/refunded |
| reviews | 10 | aspect ratings, vendor replies, one unpublished |
| favorites | 7 | multi-category wishlists |
| commission_agreements | 6 | ROI thresholds; one reached |
| commission_records | 5 | billable vs non-billable |
| payout_invoices | 1 | paid monthly commission invoice |
| campaigns | 2 | spotlight + photoshoot |
| vendor_status_logs | 4 | onboarding/audit trail |
| notifications | 2 | Laravel UUID format |

All monetary values are **EGP** and reflect realistic mid-2026 Egyptian wedding pricing: hall packages ~EGP 90k–720k, F&B EGP 180–1,800/person, bridal makeup EGP 3.5k–30k, photography EGP 18k–150k, dress rental EGP 8k–60k and purchase up to EGP 250k.

# 2. Edge cases included (for QA)

- **Unverified / phone-only customer** (`users.id=13`) — no email, phone not verified → should be blocked from submitting an inquiry until OTP-verified.
- **Pending vendor** (`Palace Hall Nasr City`) — `status=pending`, `published_at=NULL`, low completeness → must not appear in public discovery.
- **Suspended vendor** (`Studio Noor`) — `status=suspended` → hidden from listings; profile inaccessible publicly.
- **New vendor with zero reviews** (`Mariam Adel Makeup`) — `avg_rating=0`, `reviews_count=0` → empty-state on reviews; still discoverable.
- **Evening-only, alcohol-serving venue** (`Nile Pearl`) — `daytime_available=0`, `serves_alcohol=1` → day-slot filter must exclude it; alcohol filter must include it.
- **Venue missing premium amenities** (`Palace Hall`) — no stage, no generator, no valet → spec rendering must handle false/absent features gracefully.
- **Fully booked & blocked dates** — `Marassi 2026-09-10 evening = booked`, `2026-09-12 daytime = blocked`, `evening = held`; plus **price overrides** (e.g. `2026-09-11 = EGP 360,000`).
- **Cancelled & refunded booking** (`BKG-2026-04006`) — `status=cancelled`, `payment_status=refunded`, `commission_amount=0`.
- **Declined and closed inquiries** — exercise the full inquiry status machine.
- **Unpublished low-rating review** (`id=7010`, rating 2) — under moderation → must not display publicly or affect public average.
- **Pending-moderation media** (`id=9`) — must not show in the public gallery.
- **ROI reached vs not** — `Crystal Ballroom` has `roi_reached=1` (commission billable/collected); all other vendors have `roi_reached=0` (commission accrued but **not** billable).
- **Bilingual data** — every geography/category row carries Arabic (`name_ar`); vendor/user names mix Arabic and Latin script.

# 3. Verification performed

The seed was loaded into a SQL engine with full foreign-key constraints and checked:

- **Foreign-key integrity:** `PRAGMA foreign_key_check` → **0 violations**. Every `*_id` reference resolves.
- **Commission logic:** every `commission_records.is_billable` matches its vendor's `commission_agreements.roi_reached` (billable only after ROI is reached). ✔
- **Uniqueness:** one `venues` row per `vendor_id`; `favorites` pairs unique. ✔
- **Edge cases:** all of §2 confirmed present. ✔

> **Note on denormalised aggregates.** `vendors.avg_rating` and `reviews_count` are denormalised caches that the application recalculates via model observers (Deliverable 2 §10). Some seeded vendors carry representative aggregate values without an individual `reviews` row for every count — this simulates **migrated/historical ratings** and lets the team test list rendering independently of the review detail. Vendors with seeded `reviews` rows (Marassi, Crystal, Lamsa, Lumière, Studio Noor) can be used to test the recalculation job; running it will reconcile the cached values to the seeded detail.

# 4. How to load

```bash
# 1. Create the schema (Laravel migrations from Deliverable 2)
php artisan migrate

# 2. Load the seed data
mysql -u root -p farahna < wedding_seed_data.sql

# — or register it as a Laravel seeder and run —
php artisan db:seed --class=DatabaseSeeder
```

The script sets `FOREIGN_KEY_CHECKS=0` during load so insertion order is not a constraint, then re-enables it. Bundled verification queries (commented at the foot of the file) confirm vendor counts, ratings, ROI status, and booking states.

# 5. Representative JSON fixtures (for front-end / API mocking)

For teams mocking the API before the backend is ready, two representative records matching the Deliverable 3 response shapes:

**Wedding hall (discovery card → detail)**

```json
{
  "id": 100, "type": "hall", "business_name": "Marassi Beach Venue",
  "slug": "marassi-beach-venue", "area": "Marassi", "governorate": "Matrouh",
  "rating": 4.7, "reviews_count": 3, "is_verified": true, "is_featured": true,
  "price_from": "180000.00", "price_to": "650000.00", "currency": "EGP",
  "venue": { "seated_capacity": 450, "setting_type": "beachfront",
    "daytime_available": true, "evening_available": true, "availability_status": "limited",
    "chairs_count": 500, "tables_count": 60,
    "lighting_options": ["chandelier","uplighting","led_dancefloor","fairy_lights"] },
  "packages": [ { "name": "Evening Beachfront", "price": "320000.00", "time_slot": "evening" } ]
}
```

**Photographer**

```json
{
  "id": 120, "type": "photography", "business_name": "Lumière Studio",
  "area": "New Cairo — Fifth Settlement", "rating": 4.8, "reviews_count": 2,
  "is_featured": true, "price_from": "25000.00", "price_to": "150000.00", "currency": "EGP",
  "highlights": ["Cinematic","Drone","Same-day edit"],
  "services": [ { "name": "Wedding Day Coverage", "base_price": "60000.00", "price_type": "fixed" } ]
}
```

---

*End of Deliverable 5. See `wedding_seed_data.sql` for the full dataset.*
