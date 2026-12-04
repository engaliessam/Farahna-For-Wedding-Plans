# Farahna — Project Overview

## Current state (one sentence)

Farahna is a bilingual (Arabic/English, RTL) two-sided wedding-services marketplace for Egypt — Vue 3 + Vite frontend, Laravel 12 + MySQL backend — where customers discover, compare, favourite, and inquire with wedding halls, makeup artists, photographers, and dress stores while vendors and admins manage listings, leads, and a 3%-after-ROI commission model; it's a working MVP that runs on live API data (with an offline demo-data fallback) plus a full documentation/design package.

## What's included

- **Frontend** — Vue 3 (Composition API), Vite, Pinia, Vue Router, Vue I18n (AR/EN + RTL), Tailwind with a token-based "blush" design system. Features: discovery (category filter, sort, grid + decorative map), vendor profiles, multi-step inquiry flow, side-by-side compare, favourites, role-based auth, customer/vendor/admin dashboards, toasts.
- **Backend** — Laravel 12 + MySQL, 25-table schema, migrations + seed/test data, REST API (categories, vendors, inquiries, vendor console, admin), Sanctum token auth, commission/ROI engine (BookingObserver), role middleware, policies, and a Google Places "halls" lead importer (`php artisan halls:import`).
- **Design** — a live Figma file and the design-token system that drives the app.
- **Documentation** — seven formal deliverables as Word/PDF: UI/UX & Figma specs, ERD, API docs, user stories, test data, MVP spec, next-level roadmap; plus ERD/architecture diagrams and a stakeholder pitch deck (.pptx).
- **Integrations (status)** — Google Places: working (needs an API key). Payments (Paymob/Fawry), OTP/WhatsApp/SMS, email, media/CDN storage: config stubs, not live.

## User types, capabilities & limitations

### Guest / visitor
Browse and search, filter by category, sort, open vendor profiles, compare up to 4 vendors, start an inquiry.
**Limits:** favourites and compare live only in the browser (not synced); can't track inquiry status or leave reviews without an account.

### Customer (couple)
Everything a guest can do, plus register/login, an account dashboard (inquiries, bookings, favourites, reviews, profile & language/notification settings), persistent favourites, and submitting inquiries that reach a vendor.
**Limits:** bookings and payments aren't transactional yet (no live gateway); review editing and OTP verification aren't wired to live services.

### Vendor
A full console: overview KPIs, public-profile editor, media manager, packages & services, availability calendar, inquiries pipeline, bookings, reviews, and billing showing commission + ROI progress; can preview their public profile and (by design) claim an imported lead.
**Limits:** media "upload," inquiry replies, and quote actions are demo/local (UI updates, no backend persistence yet); analytics are sample data; no real notifications or payouts.

### Admin / PR agent
Admin console with platform KPIs, vendor onboarding (approve/reject), all-vendors management (feature/suspend + search), and content moderation (media + flagged reviews).
**Limits:** moderation/onboarding actions currently change on-screen state only (no API write-back yet); Campaigns and Reports tabs are placeholders.

## Project-wide limitations (today)

- No real payments (Paymob/Fawry are config stubs); no live OTP/WhatsApp/email; no real file/CDN storage.
- Several back-office write-actions are demo/local rather than persisted to the API.
- The map is decorative (no geocoordinates / real tiles).
- No automated test suite yet.
- Branding mismatch: the running app uses the new blush theme while the Figma/docs/deck still use the original burgundy.

## Improvement-discovery prompt (paste into any AI tool)

```
You are a senior product designer + full-stack architect reviewing a wedding-services
marketplace called "Farahna" for the Egyptian market.

Context:
- Two-sided marketplace: customers (couples) find and inquire with vendors in 4
  categories — wedding halls, makeup artists, photographers, dress stores.
- Bilingual Arabic/English with full RTL. Currency EGP.
- Stack: Vue 3 (Composition API, Pinia, Vue Router, Vue I18n, Tailwind),
  Laravel 12 + MySQL, Sanctum token auth.
- Monetisation: 3% commission charged to vendors only AFTER they recoup an ROI
  threshold (revenue attributed through the platform).
- Implemented today: discovery (category filter, sort, grid + decorative map),
  vendor profiles, a multi-step inquiry flow, side-by-side compare, favourites,
  role-based auth (customer/vendor/admin), customer account dashboard, vendor
  console (profile, media, packages, availability, inquiries, bookings, reviews,
  billing/commission+ROI), admin console (onboarding, vendors, moderation),
  and a Google Places importer that seeds "unclaimed" hall leads.
- NOT yet real: payments, live OTP/WhatsApp/email, real media/CDN storage,
  a true map, automated tests; several admin/vendor write-actions are demo-only.

Task:
1. Propose the highest-impact improvements to maximise experience for EACH user
   type (guest, customer, vendor, admin/PR), and for the marketplace's two-sided
   cold-start problem (empty-supply / empty-demand).
2. Cover: UX/UI, trust & safety (reviews, verification, anti-fraud), conversion
   (inquiry → booking), retention, localisation quality for Egypt, performance,
   accessibility, and monetisation.
3. For each idea give: the user it helps, expected impact (High/Med/Low),
   build effort (S/M/L), and a one-line rationale.
4. Call out the 5 things to do FIRST and why.
5. Flag risks, anti-patterns, and anything culturally important for Egyptian
   weddings I may have missed.
Return a prioritised table, then a short "do this first" list.
```
