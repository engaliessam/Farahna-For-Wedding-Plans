---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 4 of 7 · User Stories & Acceptance Criteria · MVP v1.0"
---

# 1. How to read this document

Stories follow the format **"As a [role], I want to [action], so that [benefit]"** and carry acceptance criteria in Given/When/Then form. Each story has an ID (`US-<persona>-<n>`), a priority (**P0** = MVP-critical, **P1** = MVP if capacity allows, **P2** = stretch), and is traceable to the API endpoints in Deliverable 3 and screens in Deliverable 1.

Personas: **C** = Customer (engaged couple), **V** = Vendor (hall/makeup/photographer/dress store), **A** = Admin / PR team.

---

# 2. Customer stories

## Epic C-A — Discovery & search

### US-C-01 · Location-based discovery · P0
**As a** couple planning a wedding, **I want to** find vendors near a chosen area or my current location, **so that** I can shortlist options that are realistically reachable.

*Acceptance criteria*

- **Given** I allow location access, **when** I open discovery, **then** results are sorted by distance and the map centres on me.
- **Given** I deny location access, **when** the page loads, **then** it falls back to a default city (Cairo) and prompts me to pick an area.
- **Given** I pan the map, **when** I tap "Search this area", **then** results refresh for the new bounds.
- **Given** a radius filter of 10 km, **when** applied, **then** only vendors within 10 km are returned, each showing `distance_km`.

### US-C-02 · Browse by category · P0
**As a** customer, **I want to** browse the four categories (halls, makeup, photographers, dress stores), **so that** I can plan each part of my wedding separately.

- **Given** I select "Wedding Halls", **then** only hall vendors appear with hall-specific filters.
- **Given** a category has no results for my area, **then** an empty state suggests widening the area or removing filters.

### US-C-03 · Filter & sort vendors · P0
**As a** customer, **I want to** filter and sort within a category, **so that** I can narrow to vendors that match my budget, capacity, style, and date.

- **Given** I am in Halls, **when** I set capacity ≥ 300, setting = beachfront, and "available on 2026-09-12", **then** only matching, available venues are listed.
- **Given** I apply filters, **then** the result count updates live and filters persist in the URL so the page is shareable and back-button safe.
- **Given** I choose sort = price ascending, **then** results reorder by `price_from`.
- **Given** active filters, **when** I tap "Clear all", **then** all filters reset.

### US-C-04 · Keyword search · P1
**As a** customer, **I want to** search by name or keyword, **so that** I can find a specific vendor I've heard of.

- **Given** I type "Lumière", **then** matching vendors appear ranked by relevance.

## Epic C-B — Vendor evaluation

### US-C-05 · View detailed hall profile · P0
**As a** customer, **I want to** see a hall's full specifications, **so that** I can judge whether it fits my wedding.

- **Given** a hall profile, **then** I can see area size (m²), seated/standing capacity, setting type, current availability status, day/evening availability, furniture (chairs & tables) and style, lighting options, F&B offerings with per-person pricing, all reservation tiers and pricing, parking, and amenities.
- **Given** the gallery, **when** I open an image, **then** a full-screen lightbox lets me swipe and zoom.
- **Given** pricing is hidden by the vendor, **then** a "Request quote" CTA appears instead of a price.

### US-C-06 · View artist/photographer/dress profile · P0
**As a** customer, **I want to** see a service vendor's portfolio, services, pricing, availability, reviews, credentials, and contact/location, **so that** I can assess fit and quality.

- **Given** a photographer profile, **then** I see a filterable portfolio (incl. video reels), service offerings with pricing, an availability calendar, ratings/reviews, experience/credentials, and location.
- **Given** a dress store, **when** I toggle rent/buy, **then** pricing and the CTA update accordingly.

### US-C-07 · Check availability for my date · P0
**As a** customer, **I want to** check whether a vendor is free on my event date, **so that** I don't waste time inquiring about unavailable dates.

- **Given** I enter a date, **when** the slot is booked, **then** it's clearly marked unavailable and the nearest available dates are suggested.
- **Given** a date with a price override, **then** the adjusted price is shown for that date.

### US-C-08 · Save favourites & compare · P0
**As a** customer, **I want to** save vendors and compare them, **so that** I can decide with my partner.

- **Given** I tap the heart on a vendor, **then** it's added to my favourites (optimistically) and persists across sessions.
- **Given** 2–4 saved vendors in a category, **when** I open Compare, **then** key attributes are shown side by side.
- **Given** I'm not logged in, **when** I tap save, **then** I'm prompted to log in and the action completes afterward.

### US-C-09 · Read & trust reviews · P0
**As a** customer, **I want to** read verified reviews with aspect ratings, **so that** I can trust the vendor.

- **Given** reviews exist, **then** I see overall and aspect ratings, photos, and vendor replies, sortable by most helpful/recent/rating.
- **Given** a review is from a real booking, **then** it shows a "Verified" badge.

## Epic C-C — Inquiry, booking, account

### US-C-10 · Send an inquiry · P0
**As a** customer, **I want to** send an inquiry with my event details, **so that** the vendor can respond with availability and a quote.

- **Given** a vendor profile, **when** I submit event type, date, time slot, guest count, optional budget, and message, **then** an inquiry is created with a reference and I see the expected response time.
- **Given** my phone is unverified, **when** I submit, **then** I'm asked to verify via OTP before the inquiry is sent.
- **Given** the date is fully booked, **then** I'm warned and shown alternatives before sending.

### US-C-11 · Verify phone via OTP · P0
**As a** customer, **I want to** verify my phone with a one-time code, **so that** vendors trust my inquiry and can reach me.

- **Given** I request an OTP, **then** a code arrives via WhatsApp/SMS within the stated time and a resend timer is shown.
- **Given** a wrong code, **then** I see an error and can retry within the rate limit; expired codes are rejected.

### US-C-12 · Track inquiries & bookings · P0
**As a** customer, **I want to** see the status of my inquiries and bookings, **so that** I know what to follow up on.

- **Given** my dashboard, **then** inquiries show status (new/contacted/quoted/accepted) and bookings show a status timeline and event details.
- **Given** a vendor quotes me, **then** I can confirm to create a booking.

### US-C-13 · Leave a review after the event · P1
**As a** customer, **I want to** review a vendor after my booking completes, **so that** I can help other couples.

- **Given** a completed booking, **then** I can submit one review with overall + aspect ratings and photos.
- **Given** I already reviewed that booking, **then** I cannot submit a duplicate (409) but can edit my existing review.

### US-C-14 · Use the platform in Arabic or English (RTL) · P0
**As an** Arabic-speaking customer, **I want to** use the app in Arabic with correct right-to-left layout, **so that** it feels native.

- **Given** I switch language to Arabic, **then** the entire UI mirrors to RTL, text/labels localise, and dates/numerals display per locale.

---

# 3. Vendor stories

## Epic V-A — Onboarding & profile

### US-V-01 · Get onboarded by the PR team · P0
**As a** vendor, **I want to** be onboarded with my listing set up, **so that** I can start receiving inquiries without technical hassle.

- **Given** the PR team creates my account, **when** my profile is approved, **then** I receive credentials and my listing is published.
- **Given** my application is rejected, **then** I receive the reason.

### US-V-02 · Edit my business profile · P0
**As a** vendor, **I want to** edit my profile details, **so that** customers see accurate, complete information.

- **Given** the profile editor, **when** I save changes, **then** they validate (per data rules) and a completeness meter updates.
- **Given** I'm a hall, **then** my editor includes area, capacity, setting type, furniture (chairs/tables), lighting options, day/evening, F&B policy, and parking.
- **Given** required fields are missing, **then** publishing is blocked with clear guidance.

### US-V-03 · Manage portfolio media · P0
**As a** vendor, **I want to** upload, reorder, and set a cover for my photos/videos, **so that** my work is showcased attractively.

- **Given** I upload images, **then** they appear in my gallery (pending moderation if required) and I can drag to reorder and set a cover.
- **Given** an oversized or invalid file, **then** it's rejected with a clear message.

### US-V-04 · Manage packages, tiers & services with pricing · P0
**As a** vendor, **I want to** define my reservation tiers / service offerings and pricing, **so that** customers see what I offer and what it costs.

- **Given** I create a package, **when** I set price, price type, time slot (for halls), and inclusions, **then** it appears on my profile and feeds `price_from/price_to`.
- **Given** halls, **then** I can add F&B packages with per-person pricing and minimum persons.
- **Given** a dress store, **then** I can set rent and buy pricing per item.

### US-V-05 · Manage availability calendar · P0
**As a** vendor, **I want to** set my availability (day/evening, blocked dates, price overrides), **so that** customers only inquire about open dates.

- **Given** the calendar, **when** I block a date or slot, **then** customers see it as unavailable.
- **Given** a seasonal date, **when** I set a price override, **then** that price shows for that date.
- **Given** I bulk-edit a date range, **then** all selected slots update together.

## Epic V-B — Demand management

### US-V-06 · Receive & respond to inquiries · P0
**As a** vendor, **I want to** see incoming inquiries and respond/quote, **so that** I can convert leads into bookings.

- **Given** a new inquiry, **then** I'm notified and see it in my pipeline with the customer's event details.
- **Given** an inquiry, **when** I send a quote with an amount, **then** its status becomes "quoted" and the customer is notified.
- **Given** an inquiry, **then** I can reach the customer via a WhatsApp deep-link.

### US-V-07 · Manage bookings · P0
**As a** vendor, **I want to** confirm, track, and (per policy) cancel bookings, **so that** my calendar reflects reality.

- **Given** a customer confirms a quote, **then** a booking is created and the matching availability slot is held/booked.
- **Given** I confirm a booking, **then** its status and the customer's timeline update.

### US-V-08 · Reply to reviews · P1
**As a** vendor, **I want to** reply publicly to reviews, **so that** I can show responsiveness and address feedback.

- **Given** a published review on my listing, **when** I post a reply, **then** it appears under the review with my reply timestamp.

## Epic V-C — Performance & billing

### US-V-09 · See my performance · P1
**As a** vendor, **I want to** see views, inquiries, conversion, and rating, **so that** I can understand my listing's performance.

- **Given** my overview, **then** KPI tiles show 30-day views, inquiries, conversion rate, and average rating.

### US-V-10 · Understand commission & ROI · P0
**As a** vendor, **I want to** see my progress toward the ROI threshold and when the 3% commission begins, **so that** the revenue-share model is transparent.

- **Given** my billing page, **then** I see my ROI threshold, cumulative attributed revenue, % progress, and whether commission is active.
- **Given** I haven't reached ROI, **then** commission records show as non-billable.
- **Given** I've passed ROI, **then** new bookings accrue 3% commission shown on monthly statements/invoices.

---

# 4. Admin / PR stories

## Epic A-A — Vendor lifecycle

### US-A-01 · Onboard & approve vendors · P0
**As a** PR team member, **I want to** review applications and approve or reject vendors, **so that** only quality, verified vendors go live.

- **Given** the onboarding queue, **when** I approve a vendor, **then** I can set their commission rate, ROI threshold and basis, mark them verified, and the listing publishes with a logged status change.
- **Given** I reject an application, **then** I must provide a reason, which is recorded and sent to the applicant.

### US-A-02 · Create vendor listings during onboarding · P0
**As a** PR team member, **I want to** create a vendor and owner account and build their initial listing, **so that** vendors who aren't tech-savvy are fully set up.

- **Given** a new vendor, **when** I create their profile, packages, media, and area, **then** it's ready for approval/publishing.

### US-A-03 · Feature, suspend, or edit vendors · P1
**As an** admin, **I want to** feature, suspend, or edit any vendor, **so that** I can manage marketplace quality and promotions.

- **Given** a vendor, **when** I toggle "featured", **then** they surface in featured placements with a gold badge.
- **Given** a policy violation, **when** I suspend a vendor, **then** their listing is hidden and the action is logged.

### US-A-04 · Schedule marketing / photoshoot campaigns · P1
**As a** PR team member, **I want to** create and track marketing campaigns (spotlights, social, photoshoots), **so that** I can deliver the platform's integrated marketing support and attribute results.

- **Given** a vendor, **when** I create a campaign with type, dates, and cost, **then** it's tracked and its cost can count toward the vendor's ROI basis.

## Epic A-B — Operations & moderation

### US-A-05 · Moderate media & reviews · P0
**As an** admin, **I want to** approve or hide flagged media and reviews, **so that** content stays appropriate and trustworthy.

- **Given** the moderation queue, **when** I reject an item, **then** it's hidden from public view and the owner is notified.

### US-A-06 · Manage users · P1
**As an** admin, **I want to** search and manage user accounts, **so that** I can support customers and handle abuse.

- **Given** the users table, **when** I search by name/phone/email, **then** I can view and (with permission) suspend an account.

## Epic A-C — Finance & reporting

### US-A-07 · Track commission & ROI across vendors · P0
**As an** admin, **I want to** see each vendor's ROI status and accrued commission, **so that** I can bill correctly under the 3%-after-ROI model.

- **Given** a vendor reaches their ROI threshold, **then** subsequent bookings' commission records become billable at 3%.
- **Given** a billing month, **when** I generate invoices, **then** billable records roll into per-vendor monthly invoices I can issue and mark paid.

### US-A-08 · See platform health & export reports · P1
**As an** admin, **I want to** view platform KPIs and export reports, **so that** I can make data-driven decisions and report to stakeholders.

- **Given** the dashboard, **then** I see GMV, vendor counts by status/category, inquiries, conversion, and commission accrued.
- **Given** a report, **when** I export with a date range, **then** I receive a CSV.

### US-A-09 · Role-based access (admin vs PR) · P0
**As a** platform owner, **I want to** restrict actions by role, **so that** PR agents can onboard vendors but only admins can touch finance/roles.

- **Given** a PR agent, **when** they access finance/role settings, **then** they're denied (403).
- **Given** an admin, **then** they have full access.

---

# 5. Non-functional acceptance (applies across stories)

- **Performance:** discovery list responds < 800 ms p95; profile < 1 s p95.
- **Responsive:** all customer stories pass on mobile (320px+), tablet, desktop.
- **Accessibility:** WCAG 2.2 AA; keyboard + screen-reader operable; RTL parity.
- **Reliability:** inquiry/booking submissions are idempotent; no double-booking of the same slot (enforced by unique slot constraint).
- **Security:** role/ownership enforced on every vendor/admin action; PII protected per Deliverable 3 §12.

---

*End of Deliverable 4.*
