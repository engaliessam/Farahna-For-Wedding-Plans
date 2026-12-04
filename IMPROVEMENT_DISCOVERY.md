# Farahna — Improvement Discovery & Prioritisation

*Senior product + full-stack architecture review · grounded in the current MVP (Vue 3 / Laravel 12), not a rebuild.*

## Executive summary (founders & investors)

Farahna already has unusually broad **surface coverage** for an MVP — discovery, profiles, inquiries, compare, dashboards for all three roles, a commission/ROI engine, and a Google-Places supply seeder. The gap isn't features; it's that the **core value loop is not yet closed or measured**: inquiries don't convert into bookings, bookings don't take payment, payment doesn't feed the commission ledger, and several vendor/admin actions update the screen but aren't persisted. Nothing can be optimised because nothing is instrumented.

The highest-leverage work is therefore to **make the loop real, measured, and WhatsApp-native**, then lean into the two trust/behaviour realities of the Egyptian market: WhatsApp is the default commerce channel, and cash/wallets (Vodafone Cash ~63% of wallet volume, InstaPay ~US$53bn/yr and rising) still beat card-only checkout — so payments must be plural and COD/deposit-friendly. Supply cold-start is largely de-risked by the Places importer **if** we add a "claim your profile" path; demand cold-start is cheapest via programmatic AR/EN SEO and shareable, family-friendly links.

The existential risk for this specific model (3% **after** ROI) is **disintermediation** — vendors and couples finishing the deal on WhatsApp in cash to avoid the fee. Every priority below is chosen partly to make staying on-platform worth more than the 3%.

---

## 1. Prioritised improvement table

Ranked by impact × urgency, with build effort. Impact/Effort: H/M/L and S/M/L.

| # | Improvement | Serves | Impact | Effort | One-line rationale |
|---|-------------|--------|:------:|:------:|--------------------|
| 1 | Persist write-actions to API (moderation, vendor profile/media/inquiry status, reviews) | vendor, admin | H | M | Turns demo dashboards into a real operating tool; unblocks every metric and workflow downstream. |
| 2 | Funnel analytics/events (view → inquiry → reply → booking → paid) | founders, all | H | S | You can't manage unit economics you don't measure; cheapest highest-ROI foundation. |
| 3 | WhatsApp-first inquiries + notifications (deep links now, Cloud API later) | all | H | S/M | WhatsApp is Egypt's default channel; fastest lever on inquiry→reply→booking conversion. |
| 4 | Vendor "claim your profile" on seeded Places leads (claim → verify → publish) | vendor, admin | H | M | Converts scraped supply into engaged vendors at near-zero CAC; activates the importer you built. |
| 5 | Close inquiry → booking → payment loop (Paymob: cards + wallets + InstaPay; Fawry/COD fallback) | all | H | L | No payment = no GMV, no commission, no unit economics. The business only exists once this is live. |
| 6 | Make commission/ROI ledger real (attribute confirmed-booking revenue, auto payout invoices) | vendor, admin | H | M | The 3%-after-ROI model is only trustworthy if attribution is automatic and auditable. |
| 7 | Trust stack: KYC-backed "verified" badge + reviews only from completed bookings | all | H | M | Trust is the marketplace's currency, doubly so in a cash/low-trust context; gates fake social proof. |
| 8 | Inquiry response SLA + status tracking + reminders to vendors | all | H | M | Slow vendor replies are the #1 conversion killer in services marketplaces. |
| 9 | Programmatic SEO pages: category × area, AR/EN (e.g. "قاعات أفراح في التجمع الخامس") | guest | H | M | Captures high-intent search cheaply; durable, compounding demand vs paid. |
| 10 | Shareable vendor/compare links (WhatsApp share) | customer | H | S | Egyptian weddings are family decisions; sharing shortlists drives viral, zero-cost demand. |
| 11 | Real geocoded map + "near me"/distance (lat/lng already in schema) | guest, customer | M | M | The map is decorative today; real location is a core discovery + trust signal. |
| 12 | Phone/WhatsApp as primary contact everywhere (email secondary) | all | H | S | Matches local behaviour; reduces drop-off at the contact step. |
| 13 | Bookable availability ("request this date") wired to the calendar | customer, vendor | H | M | Converts passive browsing into dated intent; feeds bookings + commission. |
| 14 | Real media storage + image CDN (responsive/lazy) | all | M | M | Current images are local/temp; performance + credibility won't scale without it. |
| 15 | Vendor self-serve onboarding wizard + completeness nudges (field exists) | vendor | H | M | Reduces supply friction to minutes; completeness scoring already in the schema. |
| 16 | Deposit protection / escrow messaging (hold deposit, release post-event) | all | H | L | Directly answers cash-culture distrust; a genuine differentiator (note regulatory diligence). |
| 17 | Saved searches + availability/price alerts via WhatsApp | customer | M | M | Retention loop that brings couples back during a months-long planning cycle. |
| 18 | Wedding budget planner / multi-category cost estimator | customer | M | M | Encourages multi-category baskets (raises take per couple) and session depth. |
| 19 | Arabic-first polish: native microcopy, Arabic-numeral + Hijri/Gregorian toggle, governorate taxonomy | all | M | S/M | Localisation quality is a trust signal; machine-y Arabic erodes credibility. |
| 20 | Accessibility pass (focus states, alt text, contrast on blush, RTL audit) | all | M | S | Broadens reach and polish at low cost; RTL correctness matters for Arabic-first users. |
| 21 | Automated tests (API feature tests for the loop + a few E2E) + CI | eng | M | M | Protects the money path as it grows; also strengthens the grad-project/engineering story. |
| 22 | Repeat/seasonality features (surface wedding season, peak-date pricing) | vendor, customer | L | M | Matches the spiky demand rhythm (summer + post-Ramadan); supply planning. |
| 23 | Unify "blush" branding across Figma/docs/deck | all | L | S | Coherence for investor materials; the app and collateral currently disagree. |

---

## 2. Do this first (the 5, sequenced by dependency × ROI)

1. **Persist the core write-actions + add funnel analytics (#1, #2).** *Foundation.* Right now admin/vendor actions and inquiry status are UI-only, so you have no real state and no funnel data. Make them write to the API and emit events (view → inquiry → reply → booking → paid). Everything below is measured against this, and your demo stops being a mockup. *Enables:* SLA tracking, ROI attribution, investor-grade metrics.

2. **Go WhatsApp-first for inquiries + notifications (#3, #12).** *Quick, huge.* Add WhatsApp deep links for "Inquire/Reply/Notify" now (you already have the wa.me helper), graduate to the Cloud API later. This is the single biggest conversion lever in Egypt and it's mostly frontend + a notification job. *Enables:* faster vendor replies (#8), retention alerts (#17).

3. **Ship vendor "claim your profile" + fast onboarding (#4, #15).** *Solves supply.* Your Places importer seeds halls as unclaimed leads — turn them on: a claim flow (verify ownership → complete profile → publish) plus a 5-minute wizard. This is near-zero-CAC supply, which is the hard side of this marketplace. *Enables:* real listings to convert the demand you're about to generate.

4. **Close booking + payments with local rails, then wire the commission ledger (#5, #6, #13).** *Turns the business on.* Inquiry → accept → booking → **Paymob (cards + Vodafone/Orange wallets + InstaPay) with Fawry/COD fallback** → commission/ROI attribution fires automatically. Without plural, cash-friendly payments, conversion (and the whole revenue model) stalls. *Enables:* GMV, take rate, payout invoices, unit economics.

5. **Stand up the trust stack (#7, #16).** *Converts demand, fights leakage.* KYC-backed verified badges, reviews gated to completed bookings (no fabricated social proof on seeded leads), and deposit protection messaging. In a cash/low-trust market this is what makes a stranger pay through your platform instead of in person. *Enables:* higher conversion and the on-platform retention that justifies the 3%.

*Why this order:* 1 makes everything measurable, 2 and 3 are cheap and fix the two cold-start sides, 4 is the heavy revenue unlock that needs 1–3 in place to matter, and 5 protects the loop from the disintermediation risk that 4 otherwise amplifies.

---

## 3. Risks & anti-patterns

**Business model / marketplace health**
- **Disintermediation is the existential risk.** WhatsApp + cash culture make it trivial for both sides to close off-platform and dodge the 3%. The model survives only if on-platform delivers leads, payment convenience, deposit protection, reviews, and repeat business worth more than the fee. Treat attribution and on-platform value as a first-class product problem, not an afterthought.
- **3%-after-ROI = long runway to revenue.** No commission until each vendor recoups attributed spend, so attribution disputes are likely. Make the ROI ledger transparent and vendor-visible (you've started this) or vendors will distrust the first invoice.
- **Empty-marketplace / fake-supply trap.** Seeded leads must stay clearly "unclaimed," with **no fabricated ratings** (the current pending-and-unrated approach is correct). Fake social proof is both trust-destroying and legally risky.

**Cultural & market context (Egypt)**
- **Payments must be plural.** Card-only checkout will throttle conversion. Prioritise Vodafone/Orange Cash, InstaPay, Meeza, and **cash/COD or deposit-on-delivery** as fallbacks. ([CBE InstaPay/Meeza growth](https://www.transfi.com/blog/egypts-instapay-and-meeza-digital-wallet-growth-in-north-africa), [cash still dominant](https://payatlas.com/countries/egypt-eg))
- **WhatsApp is the channel, not email.** Default contact, inquiry, and notifications to WhatsApp/phone; email is secondary. ([WhatsApp Business in Egypt](https://www.wapikit.com/blog/global-whatsapp-business-statistics-2025))
- **Weddings are family decisions.** Mothers, sisters, and in-laws co-decide — single-user accounts miss this. Shareable shortlists/compare links and (later) shared boards fit the real buying unit.
- **Seasonality & trust signals.** Demand spikes (summer, post-Ramadan/Eid); plan supply + marketing around it. Local trust cues — verified phone, real venue photos, visible reviews, deposit protection — resonate more than generic badges.

**Technical / UX**
- **Don't demo UI-only actions as if real** — persist before any investor/stakeholder demo (#1).
- **Payment security:** verify Paymob/Fawry webhooks server-side, idempotent booking state, never trust client amounts.
- **Performance:** move off local/temp images to a CDN before scaling listings; lazy-load discovery.
- **Arabic/RTL quality:** invest in native microcopy and a real RTL audit; machine Arabic undercuts trust.
- **No automated tests** around the money path is a growing liability — add feature tests as the loop lands.
- **Scraping limits:** respect Google Places usage terms; don't scrape Instagram/Facebook HTML.

---

## 4. By stakeholder (quick lens)

- **Founders/CEO:** the next quarter is about turning on GMV and proving retention beats disintermediation — sequence 1→5 above; instrument everything; defend the take rate with on-platform value.
- **Product:** the loop (inquiry→booking→pay→review) is the spine; most "features" should be judged by whether they move a step of it. WhatsApp + trust are the conversion multipliers.
- **Engineering:** all five "do-first" items fit the current Laravel/Vue stack — they're persistence, a payment integration, a claim flow, notifications, and analytics events; no rebuild. Add tests around payments/commission.
- **Investors:** differentiation = Egypt-native trust + payments + a supply-seeding engine (Places → claim) most competitors lack, against a large, growing, under-digitised wedding market.

---

*Sources:* [Egypt InstaPay & Meeza growth (Transfi)](https://www.transfi.com/blog/egypts-instapay-and-meeza-digital-wallet-growth-in-north-africa) · [Egypt payments — cash still dominant, COD fallback (PayAtlas)](https://payatlas.com/countries/egypt-eg) · [Egypt payments transformation (Thunes)](https://www.thunes.com/insights/trends/egypts-payments-transformation-a-regional-hub-in-the-making/) · [WhatsApp Business statistics 2025 (Wapikit)](https://www.wapikit.com/blog/global-whatsapp-business-statistics-2025) · [Digital 2025: Egypt (DataReportal)](https://datareportal.com/reports/digital-2025-egypt)
