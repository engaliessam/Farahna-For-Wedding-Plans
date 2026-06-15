---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 6 of 7 · MVP Technical Specification · v1.0 · June 2026"
---

# 1. Executive summary

Farahna is a location-based marketplace that connects engaged couples in Egypt with vetted wedding-service vendors across four categories — **wedding halls, makeup artists, photographers, and dress stores**. Couples discover vendors near them, compare detailed profiles, check availability, and send inquiries that convert to bookings. Vendors get a managed listing, a self-service dashboard, and integrated marketing support from the platform's PR team. The platform monetises through a **revenue-share model: a 3% commission that activates only after a vendor reaches an agreed ROI threshold**, aligning the platform's success with the vendor's.

This document specifies the MVP scope, technology stack and the rationale behind it, the system architecture, non-functional requirements, deployment approach, and a phased delivery roadmap with effort estimates. It consolidates Deliverables 1–5 (design, data model, API, user stories, test data) into an engineering plan that a team can execute immediately.

# 2. Goals & success metrics

| Goal | MVP success metric |
|---|---|
| Prove discovery → inquiry funnel | ≥ 8% visitor-to-inquiry rate in launch governorates (Cairo, Giza) |
| Onboard quality supply | 120+ verified vendors across 4 categories at launch |
| Vendor value | ≥ 30 inquiries/vendor/quarter for featured vendors |
| Monetisation readiness | Commission/ROI engine live and reconciling correctly |
| Experience | Discovery p95 < 800 ms; mobile Lighthouse ≥ 90; WCAG 2.2 AA |

# 3. Personas (summary)

- **Couple (customer):** mobile-first, Arabic-first, shortlists 3–5 vendors per category, decides with a partner and family.
- **Vendor:** hall manager / makeup artist / photographer / dress store owner; varying tech comfort; wants qualified leads with minimal admin.
- **Admin / PR agent:** onboards and verifies vendors, moderates content, runs marketing, manages commission/ROI and reporting.

# 4. Feature set

## 4.1 In scope (MVP)

1. **Discovery:** location-based search (GPS + area + radius), map + list, category-aware filters, sort, keyword search.
2. **Vendor profiles:** rich hall profiles (area, capacity, setting, furniture, lighting, day/evening, F&B, reservation tiers & pricing, current availability) and service-vendor profiles (portfolio, services & pricing, availability calendar, reviews, credentials, contact/location).
3. **Inquiry & booking:** multi-step inquiry, OTP phone verification, vendor quoting, booking confirmation with deposit summary, status timelines.
4. **Reviews & favourites:** verified reviews with aspect ratings and vendor replies; wishlists and basic comparison.
5. **Vendor dashboard:** profile/media/packages/services/availability management, inquiry & booking pipeline, performance KPIs, commission/ROI view.
6. **Admin / PR console:** vendor onboarding & approval, content moderation, commission/ROI engine, marketing campaigns, users, reports.
7. **Platform:** bilingual Arabic/English with full RTL, responsive (mobile/tablet/desktop), notifications (WhatsApp/SMS/email), payment-deposit integration (Paymob/Fawry), accessibility AA.

## 4.2 Out of scope (deferred — see Deliverable 7)

In-app chat, native mobile apps, online full-payment & escrow, AI recommendations, multi-city expansion tooling beyond launch governorates, vendor subscription tiers, public vendor API, advanced analytics suite, loyalty/referrals, and additional categories (catering, cars, invitations, planners). These are explicitly excluded from MVP to protect the timeline.

# 5. Technology stack & rationale

| Layer | Choice | Rationale |
|---|---|---|
| **Frontend** | **Vue 3.5** (Composition API, `<script setup>`), Vite, Pinia, Vue Router, Vue I18n, Tailwind CSS | Component-based as required; Vue 3's reactivity + Composition API suit a filter/map-heavy SPA; Vite gives fast DX; Pinia for state; Vue I18n handles AR/EN + RTL cleanly |
| **Backend** | **Laravel 12** (PHP 8.3) | Current stable with security support through Feb 2027; mature ecosystem (Sanctum, Horizon, Scout, Telescope). *Laravel 13 (released Mar 2026) is available and a low-friction upgrade; the codebase targets patterns compatible with both.* |
| **API auth** | Laravel **Sanctum** | SPA cookie sessions for the web app + bearer tokens for future mobile; lightweight vs Passport/OAuth which the MVP doesn't need |
| **Database** | **MySQL 8.0+ (8.4 LTS recommended)**, InnoDB, utf8mb4 | Required; 8.x adds CTEs, window functions, JSON, and spatial indexing used by discovery (see Deliverable 2) |
| **Cache / queue** | **Redis** + Laravel Horizon | Caching hot listings, sessions, and async jobs (media processing, notifications, commission rollups) |
| **Search** | MySQL **FULLTEXT** for MVP → **Meilisearch** later | FULLTEXT is sufficient at launch scale; clean upgrade path documented in Deliverable 7 |
| **Storage / media** | S3-compatible object storage + image CDN, on-the-fly resizing | Vendors are media-heavy; offload images from the app servers |
| **Payments** | **Paymob / Fawry** (Egypt) | Local card + wallet + Fawry cash acceptance for deposits |
| **Messaging** | WhatsApp Business API + SMS gateway | OTP and inquiry notifications; WhatsApp is the dominant channel in Egypt |
| **Infra** | Docker, Nginx, CI/CD (GitHub Actions), cloud region near Egypt (EU/MEA) | Reproducible builds, low latency to users |
| **Quality** | PHPUnit/Pest, Vitest, Playwright (E2E), Larastan, ESLint/Prettier, axe | Automated correctness, type safety, and accessibility gates in CI |

# 6. Architecture

## 6.1 Topology

A **decoupled SPA + REST API**: the Vue 3 app is a static bundle served from a CDN and talks to a Laravel JSON API over HTTPS. This cleanly satisfies the required stack (Vue 3 frontend, Laravel backend, MySQL), enables independent deploys, and leaves a ready path to a future native mobile client reusing the same API.

![Farahna MVP architecture — decoupled Vue 3 SPA over a Laravel 12 REST API, with MySQL, Redis, object storage/CDN, async workers, and Egyptian third-party services (Paymob/Fawry, WhatsApp/SMS, maps, email).](arch.png){width=6.3in}

## 6.2 Key architectural decisions

1. **Decoupled API over Inertia/monolith.** Chosen for mobile-readiness and a clean front/back contract, accepting slightly more auth/CORS setup (Sanctum handles this).
2. **Single `vendors` table + 1:1 `venues` detail** rather than a table per category — keeps discovery queries uniform while still modelling rich hall specs (Deliverable 2 §4).
3. **Denormalised discovery fields** (`avg_rating`, `min/max_price`) maintained by observers so list endpoints stay index-only and fast.
4. **Commission/ROI as an event-driven engine** — a `BookingObserver` updates cumulative revenue and flips `roi_reached`; a monthly scheduled job rolls billable records into invoices. Business rule lives in one place and is fully auditable.
5. **Async by default** — media processing, notifications, and aggregate recalcs run on Horizon queues to keep request latency low.
6. **Spatial search in-DB** — generated `POINT` + `SPATIAL INDEX` avoids a separate geo service at MVP scale.
7. **i18n/RTL as a system constraint** — locale middleware, translation files, logical-property CSS, and mirrored components from day one (Deliverable 1 §9.4).

# 7. Non-functional requirements

| Area | Requirement |
|---|---|
| Performance | Discovery list p95 < 800 ms; profile < 1 s; image lazy-load + CDN; cache hot queries in Redis |
| Scalability | Stateless API behind a load balancer; horizontal scale of API + workers; MySQL read replica for discovery |
| Availability | 99.5% MVP target; health checks; graceful degradation if search/payments are down |
| Security | See §8 |
| Accessibility | WCAG 2.2 AA; keyboard + screen-reader; RTL parity (Deliverable 1 §7) |
| i18n | Arabic-first + English; RTL/LTR; locale-aware dates, numerals, currency (EGP) |
| SEO | SSR/prerender of public vendor & category pages (or hybrid) for indexability; structured data (LocalBusiness) |
| Observability | Centralised logs, error tracking (Sentry), uptime + APM, audit logs for admin actions |

# 8. Security & compliance

- **AuthN/Z:** Sanctum auth; role middleware (customer/vendor/admin/pr_agent) + per-resource policies (ownership) on every vendor/admin route.
- **Data protection:** aligns with **Egypt's Personal Data Protection Law (Law 151/2020)** — consent capture, data-subject rights, minimal PII exposure (contact details gated behind inquiries), encryption in transit (TLS) and at rest.
- **Payments:** PCI handled by Paymob/Fawry (no raw card data stored); webhook signature verification; deposits only in MVP.
- **Abuse & integrity:** rate limiting (public/auth/OTP tiers), OTP throttling, upload type/size/virus checks, content moderation queue, idempotent submissions, no double-booking (unique slot constraint).
- **Privacy by design:** public endpoints never return phone/email; admin impersonation is audited; soft-delete + retention policy for financial records.

# 9. Deployment & infrastructure

- **Environments:** `local` (Docker Compose) → `staging` → `production`; infra-as-code; secrets in a vault.
- **CI/CD:** GitHub Actions — lint, static analysis (Larastan/ESLint), unit + E2E tests, build, containerise, deploy on green; DB migrations gated and reversible.
- **Runtime:** containers behind Nginx + load balancer; Horizon workers and the scheduler as separate processes; Redis + managed MySQL (primary + replica); object storage + CDN; cloud region with low latency to Egypt (EU-South/MEA).
- **Backups & DR:** automated daily MySQL backups + binlog PITR; object-storage versioning; tested restore runbook.
- **Releases:** trunk-based with feature flags; blue/green or rolling deploys; post-deploy smoke tests.

# 10. Development roadmap & effort estimates

Assumes a core team of **1 backend (Laravel), 2 frontend (Vue), 1 product designer, 1 shared PM/QA**, with part-time DevOps. Estimates are in **person-weeks (pw)**; phases overlap where dependencies allow.

| Phase | Scope | Key deliverables | Effort |
|---|---|---|---:|
| **0 · Discovery & design** | Finalise design system & Figma, flows, API contract | Deliverables 1–4 finalised, component library in Figma | 3 pw |
| **1 · Foundations** | Repos, CI/CD, Docker, DB schema/migrations, auth (Sanctum + OTP), base API, design-system components in Vue | Working auth, seeded DB (Deliverable 5), shared UI kit | 4 pw |
| **2 · Catalogue & discovery** | Categories, vendors, venues, media, search/filter/sort, map, public profiles (hall + service) | Browse, filter, map, full profiles | 7 pw |
| **3 · Inquiry, booking, reviews** | Availability calendar, inquiry flow, OTP gating, bookings, reviews, favourites, comparison | End-to-end inquiry→booking, reviews | 6 pw |
| **4 · Vendor dashboard** | Profile/media/packages/services/availability editors, inquiry & booking pipeline, KPIs, ROI view | Self-service vendor console | 6 pw |
| **5 · Admin/PR & commission** | Onboarding/approval, moderation, commission/ROI engine, invoices, campaigns, users, reports | Back-office + monetisation engine | 6 pw |
| **6 · Hardening & launch** | Payments (Paymob/Fawry), performance, security, accessibility & RTL QA, SEO, UAT, deploy | Production launch in Cairo/Giza | 4 pw |
| | | **Total** | **~36 pw** |

With the assumed team running phases in parallel, this maps to a **~16–18 week (≈4 months)** calendar to MVP launch, with a 2-week buffer recommended. A lean "private beta" (discovery + profiles + inquiries, phases 0–3) is reachable in **~9–10 weeks**.

```
Wk:      1   2   3   4   5   6   7   8   9  10  11  12  13  14  15  16
P0 ███
P1     ██████
P2         ███████████
P3                 ██████████
P4                         ██████████
P5                                 ██████████
P6                                         ████████  → Launch
```

# 11. Team & roles

Product designer (Figma + design system), Backend engineer (Laravel/API/DB/commission engine), 2 Frontend engineers (Vue SPA, dashboards, RTL), shared PM/QA (specs, UAT, accessibility), part-time DevOps (infra/CI), plus the PR/operations team for vendor onboarding and content (non-engineering).

# 12. Risks & mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Supply cold-start (too few vendors) | Weak discovery | PR-led onboarding + photoshoots before launch; seed launch governorates first |
| RTL/bilingual complexity underestimated | Rework | RTL as a day-one constraint; mirrored components; locale QA each sprint |
| Commission/ROI rules misimplemented | Billing disputes | Single event-driven engine, fully audited, with unit tests and the verified seed (Deliverable 5) |
| Media performance | Slow profiles | CDN + on-the-fly resizing + lazy-load from the start |
| Payment integration friction (Egypt) | Launch delay | Deposits-only in MVP; isolate behind an interface; sandbox early |
| Scope creep from Deliverable 7 | Timeline slip | Strict MVP gate; deferred features tracked separately |

# 13. Assumptions

- Launch focuses on Cairo & Giza governorates, expanding to Alexandria and the North Coast post-MVP.
- Vendors are onboarded by the PR team (assisted), not fully self-serve, at launch.
- Only **deposits** are transacted on-platform in MVP; full payment/escrow is deferred.
- Pricing/currency is EGP; Arabic is the primary locale.

---

*End of Deliverable 6.*
