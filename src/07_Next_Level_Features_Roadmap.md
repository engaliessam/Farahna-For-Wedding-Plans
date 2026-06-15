---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 7 of 7 · Next-Level Features Roadmap (Post-MVP) · v1.0"
---

# 1. Purpose

This roadmap captures **15 features that extend the MVP but are deliberately excluded from the initial release** to protect the launch timeline and keep the first version focused on the core discovery → inquiry → booking loop. Each item lists its rationale and an estimated complexity (**Low** ≈ 1–2 weeks, **Medium** ≈ 3–6 weeks, **High** ≈ 7+ weeks / multi-team). Features are grouped into five tracks: **User Experience, Vendor Tools, Marketing & Analytics, Monetisation, and Community.**

A suggested sequencing view is in §7.

# 2. User experience

| # | Feature | Rationale | Complexity |
|---|---|---|---|
| 1 | **In-app chat / messaging** | Real-time, on-platform vendor↔couple conversation keeps communication (and attribution for the ROI/commission model) inside Farahna instead of leaking to WhatsApp. Drives conversion and trust. | High |
| 2 | **AI recommendations & "complete your wedding" bundles** | Suggest complementary vendors (a photographer who pairs with a chosen hall) and budget-fit shortlists. Increases cross-category bookings and average value. Needs enough behavioural data first. | High |
| 3 | **Native mobile apps (iOS/Android)** | The audience is mobile-first; native apps add push notifications, smoother galleries, and retention. Deferred because the responsive PWA covers MVP and the decoupled API already makes apps a clean follow-on. | High |
| 4 | **Wedding planning suite (budget tracker, checklist, timeline)** | Turns Farahna from a directory into a planning hub couples return to weekly, lifting engagement and stickiness. Standalone from the core funnel, so it can follow. | Medium |
| 5 | **360° / AR virtual venue tours** | Immersive hall tours reduce site visits and help out-of-city couples (e.g. North Coast venues). High production and viewer complexity; premium differentiator once supply is established. | High |

# 3. Vendor tools

| # | Feature | Rationale | Complexity |
|---|---|---|---|
| 6 | **Full self-serve vendor onboarding + automated verification** | MVP onboarding is PR-assisted; self-serve (with document/KYC automation) is needed to scale supply beyond what the PR team can manually process. | Medium |
| 7 | **Calendar sync (Google/iCal) & multi-staff scheduling** | Lets vendors manage availability where they already work and supports teams (e.g. a makeup artist with assistants, a photographer with second shooters). Reduces double-booking and stale calendars. | Medium |
| 8 | **Vendor CRM + quote builder** | A richer lead pipeline with templated quotes, follow-up reminders, and conversion tracking helps vendors close more inquiries — directly improving the metric that triggers commission. | Medium |
| 9 | **Vendor mobile app** | Vendors want instant lead alerts and on-the-go replies. Valuable for responsiveness but follows the customer app and reuses the same API. | High |

# 4. Marketing & analytics

| # | Feature | Rationale | Complexity |
|---|---|---|---|
| 10 | **Advanced analytics & attribution dashboard** | Cohort, funnel, and source attribution for the platform and per-vendor performance; underpins data-driven growth and proves marketing ROI (feeding the commission model's ROI basis). | Medium |
| 11 | **SEO content engine — blog & "real weddings"** | Editorial content and real-wedding features drive organic acquisition (high-intent search like "beachfront wedding venues North Coast") at low CAC. Mostly additive to the public site. | Low–Medium |
| 12 | **Referral & affiliate programme** | Couples and planners refer other couples/vendors; a tracked referral loop lowers acquisition cost. Needs reward accounting and anti-abuse. | Medium |

# 5. Monetisation

| # | Feature | Rationale | Complexity |
|---|---|---|---|
| 13 | **Online full payment, instalments & escrow** | MVP handles deposits only. Full payment with milestone/escrow release deepens platform trust and unlocks more commission capture — but adds significant payment, refund, and compliance complexity. | High |
| 14 | **Vendor subscription tiers & paid featured placement (ad marketplace)** | A second revenue stream alongside commission: premium listings, boosted placement, and lead-volume tiers. Builds on existing `is_featured`; needs billing, ranking fairness, and an ads console. | Medium |
| 15 | **New service categories (catering, cars, DJs/entertainment, invitations, planners)** | Expanding categories grows wallet share per wedding and cross-sell. The schema (`vendor_categories` + flexible packages/services) is already designed for it; each category is an incremental Medium effort for category-specific specs and filters. | Medium (per category) |

# 6. Community (bonus track)

While the brief asks for 10–15 features, two community items are worth flagging as natural follow-ons that compound retention:

- **Couple community / Q&A forum** — couples ask and share vendor experiences, increasing organic content and trust *(Medium)*.
- **Loyalty & verified-review incentives** — reward verified post-event reviews to grow trustworthy supply-side social proof *(Medium)*.

# 7. Suggested sequencing (impact vs effort)

A pragmatic post-MVP order, balancing revenue, retention, and supply scaling:

| Wave | Focus | Items |
|---|---|---|
| **Wave 1 (0–3 mo post-launch)** | Close the loop & scale supply | In-app chat (1), self-serve onboarding (6), analytics dashboard (10), SEO content (11) |
| **Wave 2 (3–6 mo)** | Monetise & retain | Subscription/featured tiers (14), new categories (15), planning suite (4), CRM + quote builder (8) |
| **Wave 3 (6–12 mo)** | Deepen platform | Native apps (3, 9), full payment/escrow (13), referral programme (12), calendar sync (7) |
| **Wave 4 (12 mo+)** | Differentiate | AI recommendations (2), 360°/AR tours (5), community & loyalty |

**Guiding principle:** features that reinforce on-platform attribution (chat, full payment) and supply scaling (self-serve onboarding) come first, because they strengthen the 3%-after-ROI commission model the business depends on. Differentiators that need data or scale (AI, AR) come once the marketplace has both.

---

*End of Deliverable 7. This completes the seven-part MVP specification for Farahna.*
