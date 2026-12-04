# Farahna — Manual Test Cases (QA)

Execute these against the running app. **Priority:** H/M/L. **Mode:** `Demo` = frontend
only (mock data, no backend); `Live` = backend running (`php artisan serve`, migrated +
seeded); `Both` = works either way (Live persists to DB, Demo updates the UI optimistically).

**Setup**
- Frontend: `cd frontend && npm run dev` → open the printed URL.
- Live extras: `cd farahna && php artisan migrate --seed && php artisan serve`.
- Demo logins on `/login`: Customer / Vendor / Admin buttons.
- IDs map to `FEATURES.md` (e.g. A2 = category discovery).

---

## A. Discovery & browsing

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-A-01 | Landing renders | Open `/` | Serif hero, search bar, 4 category chips, featured cards, popular areas, how-it-works | H | Both |
| TC-A-02 | Category filter | Click "Photographers" chip / go `/photographers` | Only photographer vendors show; chip highlighted; count updates | H | Both |
| TC-A-03 | Each category differs | Visit /halls, /makeup, /photographers, /dress-stores | Each shows distinct vendors (not the same list) | H | Both |
| TC-A-04 | Sort | On discovery, change Sort → "Price: low to high" | Cards reorder by ascending price | H | Both |
| TC-A-05 | Grid/Map toggle | Click "Map" | List + decorative map panel with price pins; "Grid" returns to grid | M | Both |
| TC-A-06 | Vendor card content | Inspect a card | Category caps, name, gold rating·reviews, area, "from EGP … / unit", Popular/Verified badges | H | Both |
| TC-A-07 | Hall profile | Open a hall (e.g. Marassi) | Cover, key specs, spaces, packages, F&B, reviews, trust strip | H | Both |
| TC-A-08 | Service-vendor profile | Open a makeup/photo/dress vendor | "Services & pricing" section instead of hall specs; no crash | H | Both |
| TC-A-09 | Empty state | Filter to a category with no matches (or stop backend mid-search) | Friendly "No matches" message, no error | M | Both |
| TC-A-10 | Arabic / RTL | Click language toggle (ع/EN) | UI flips to Arabic + RTL; layout mirrors correctly | M | Both |

## B. Inquiry → booking → payment

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-B-01 | Open inquiry | Vendor profile → "Inquire now" | 4-step modal opens at step 1 (Details) | H | Both |
| TC-B-02 | Consent gate | Reach step 3, leave consent unchecked | "Send inquiry" is disabled until consent ticked | M | Both |
| TC-B-03 | Submit inquiry | Complete steps → Send | Success screen with reference `INQ-…`; deposit-protection note shown | H | Both |
| TC-B-04 | WhatsApp handoff | On success, click "Continue on WhatsApp" | Opens wa.me to the vendor with a prefilled message incl. the reference | H | Both |
| TC-B-05 | Vendor notified | Submit inquiry (Live) | A WhatsApp send is logged to `storage/logs/laravel.log` (`[WhatsApp→…]`) | M | Live |
| TC-B-06 | Convert to booking | Vendor console → Inquiries → "Book" → enter amount | Row status becomes `converted`; toast "Booking created" | H | Both |
| TC-B-07 | Confirm booking | Vendor console → Bookings → "Confirm" on a pending row | Status → `confirmed`; toast | H | Both |
| TC-B-08 | Complete booking | "Mark completed" on a confirmed row | Status → `completed`; toast "commission attributed" | H | Both |
| TC-B-09 | Commission record (Live) | After TC-B-06, check `commission_records` table | A row exists for the booking (pending/billable per ROI) | M | Live |
| TC-B-10 | ROI roll-up (Live) | Complete enough bookings to pass the vendor's `roi_threshold` | `commission_agreements.roi_reached` flips true; records become billable | M | Live |
| TC-B-11 | Pay deposit (test mode) | Customer → Bookings → "Pay deposit" on an unpaid booking | Settles instantly; payment → `partial`, status → `deposit_paid` | H | Both |
| TC-B-12 | Pay deposit (live keys) | With Paymob keys set, "Pay deposit" | Redirects to the Paymob iframe | M | Live+keys |

## C. Compare, favourites, sharing

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-C-01 | Add to compare | Click ＋ on 2–3 cards | Floating compare bar shows the count + names | H | Both |
| TC-C-02 | Max 4 | Try to add a 5th | Blocked at 4 | L | Both |
| TC-C-03 | Compare page | Compare bar → "Compare now" | Side-by-side table; "Best" tag on lowest price & top rating | H | Both |
| TC-C-04 | Remove / persist | Remove one; reload the page | Selection persists across reload (localStorage) | M | Both |
| TC-C-05 | Favourite | Vendor profile → "Save" | Label → "Saved ✓"; toast; persists on reload | M | Both |
| TC-C-06 | Share vendor | Vendor profile → "Share" | Native share sheet, or link copied + WhatsApp picker opens | M | Both |
| TC-C-07 | Share shortlist | Compare page (≥2) → "Share shortlist" | Builds `/compare?v=slug1,slug2`; copied/shared | M | Both |
| TC-C-08 | Shortlist link hydrates | Open a `/compare?v=…` link in a fresh tab | The comparison loads with those exact vendors | H | Both |

## D. Auth & accounts

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-D-01 | Register customer | `/login` → Create account → fill, role Customer | Account created; routed to `/account` | H | Both |
| TC-D-02 | Register vendor | Create account, role Vendor | Routed to vendor console `/dashboard` | H | Both |
| TC-D-03 | Validation | Submit with bad email / short password | Inline errors; no submit | M | Both |
| TC-D-04 | Login email+password (Live) | Sign in with a seeded user | Logged in; real token stored | H | Live |
| TC-D-05 | Wrong password (Live) | Sign in with wrong password | "Invalid credentials" (401), not logged in | H | Live |
| TC-D-06 | OTP request | Phone tab → enter phone → Send code | Code screen; dev code shown on-screen (local) / logged | H | Both |
| TC-D-07 | OTP verify | Enter the code → Verify | Logged in, routed to home; Demo fallback code = `123456` | H | Both |
| TC-D-08 | OTP wrong code | Enter a wrong 6-digit code | "Invalid or expired code"; stays on screen | M | Both |
| TC-D-09 | Guard redirect | While logged out, open `/account` directly | Redirected to `/login` | M | Both |
| TC-D-10 | Persist session | Log in, then navigate to `/` | Still logged in (nav shows account + avatar) | H | Both |
| TC-D-11 | Logout | Click Log out | Returns to guest state | M | Both |
| TC-D-12 | Customer profile tab | `/account` → Profile & settings → edit + Save | Form saves; "Saved ✓"; language switch works | M | Both |

## E. Vendor console

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-E-01 | Overview | Vendor console → Overview | KPIs, ROI progress bar, recent inquiries, "Claim your business" banner | H | Both |
| TC-E-02 | Profile editor | Profile tab → edit → Save changes | "Saved ✓"; "Preview as customer" opens the public profile | M | Both |
| TC-E-03 | Media manager | Media tab → "＋ Upload" | A new pending tile appears; Set cover / Delete work | M | Demo |
| TC-E-04 | Availability | Availability tab → click a Day/Eve slot | Status cycles available→booked→blocked→override; month ‹ › works | M | Demo |
| TC-E-05 | Logout from console | Console topbar → Log out | Returns to `/login` | L | Both |
| TC-E-06 | Claim search | `/claim` (or banner) → search a name | Matching unclaimed leads listed | H | Both |
| TC-E-07 | Claim a lead | Click "This is my business" | Success "claim submitted, pending verification" | H | Both |
| TC-E-08 | Claim already taken (Live) | Claim a lead already claimed | 409 handled; toast "just claimed — pick another" | L | Live |

## F. Admin / PR console

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-F-01 | Funnel widget | Admin → Dashboard | Conversion funnel card (views→inquiries→bookings→paid) + most-viewed | M | Both |
| TC-F-02 | Onboarding approve | Vendor onboarding → Approve | Row leaves the queue; toast; (Live) vendor becomes active | H | Both |
| TC-F-03 | Onboarding reject | Reject a row | Row leaves the queue; toast | M | Both |
| TC-F-04 | Vendor search | Vendors tab → type a name | Table filters live | M | Both |
| TC-F-05 | Feature toggle | Vendors → Feature/Unfeature | "★ Featured" toggles; (Live) persists to DB | M | Both |
| TC-F-06 | Suspend toggle | Vendors → Suspend/Restore | Status flips; (Live) persists + logs | M | Both |
| TC-F-07 | Moderation | Moderation → Approve/Reject media, Publish/Hide reviews | Item leaves the queue; toast; empty-state when cleared | M | Both |

## G. Trust & safety

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-G-01 | Verified badge | View a verified vendor card/profile | "✔ Verified" badge shows | M | Both |
| TC-G-02 | Trust strip | Open any vendor profile | Verified vendor / Deposit protection / Real reviews strip | M | Both |
| TC-G-03 | Verified-booking tag | Reviews section | Reviews from real bookings show a "Verified booking" tag | M | Both |
| TC-G-04 | Review gating (Live) | Try `POST /vendors/{id}/reviews` without a completed booking | 403 "only a completed booking" | H | Live |

## H. Platform / cross-cutting

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-H-01 | Analytics fires (Live) | Open a vendor profile, then check `events` table | A `vendor_view` row exists with session id | M | Live |
| TC-H-02 | Offline fallback | Stop the backend, browse discovery | Site still shows demo data + "demo data (API offline)" hint | H | Both |
| TC-H-03 | Toasts | Trigger any action button (Save, Quote…) | A toast appears bottom-center and auto-dismisses | L | Both |
| TC-H-04 | 500 sanity (Live) | Hit `GET /api/v1/categories` | 200 JSON (not 500) — confirms base Controller fix | H | Live |

## I. Tooling

| ID | Scenario | Steps | Expected | Pri | Mode |
|----|----------|-------|----------|-----|------|
| TC-I-01 | Places import (dry) | `php artisan halls:import --dry --areas="Zamalek"` (key set) | Lists matching halls; writes nothing | M | Live+key |
| TC-I-02 | Places import (write) | `php artisan halls:import --areas="Zamalek"` | Creates `pending` unclaimed vendors; visible in Admin → Vendors | M | Live+key |
| TC-I-03 | Seed loads | `php artisan migrate:fresh --seed` | Completes with no errors; demo data present | H | Live |

## Negative / edge cases (must-pass)

| ID | Scenario | Expected |
|----|----------|----------|
| TC-N-01 | Submit inquiry without consent | Blocked |
| TC-N-02 | Complete a non-confirmed booking (Live) | 409 "only a confirmed booking can be completed" |
| TC-N-03 | Pay when already paid | "Pay deposit" button hidden once paid |
| TC-N-04 | OTP after 5 wrong tries (Live) | Code burned; must request a new one |
| TC-N-05 | Admin action as non-admin (Live) | 403 from the API |
| TC-N-06 | Very long names / Arabic input in forms | No layout break; saved/displayed correctly |
