# Commission & Pricing — Open Decisions Requiring Stakeholder Alignment

The MVP implements a **3% commission that activates only after a vendor reaches an agreed ROI threshold**. The engine is **built and fully configurable per vendor** (`commission_agreements`, `commission_records`, `payout_invoices` + `BookingObserver`), so the items below are **business decisions to finalize — not re-architecture**. Each lists the decision, the options, the assumption the build currently runs on (so engineering isn't blocked), and the suggested owner.

> There are no existing vendor agreements or pricing models to reference; treat every assumption below as provisional until signed off.

## 1. Pricing structure
- **Decision:** Is commission the *only* revenue stream at launch, or also listing / subscription / paid-featured fees?
- **Options:** (a) commission-only; (b) commission + paid "featured" placement; (c) commission + vendor subscription tiers.
- **Current assumption:** commission-only. `vendors.is_featured` exists but is **not monetised** in MVP (it's a placement flag).
- **Owner:** Commercial / Founders.

## 2. Commission timing & trigger
- **Decision:** On which event is the 3% calculated and *collected* — inquiry, confirmed booking, deposit paid, or event completed? Invoiced when?
- **Options:** accrue per confirmed booking and bill monthly *(current build)*; vs. charge only on completed event; vs. charge at deposit.
- **Current assumption:** accrues on **confirmed booking**, becomes **billable only after ROI is reached**, then rolls into **monthly** `payout_invoices`. Only **deposits** are transacted on-platform in MVP (full payment/escrow deferred — Deliverable 7).
- **Owner:** Finance + Commercial.

## 3. ROI threshold calculation
- **Decision:** What counts toward ROI, and how is the threshold set per vendor?
- **Options:** `roi_basis = attributed_revenue` (cumulative platform-attributed bookings) vs. `marketing_spend_recovered` (vendor recovers PR/photoshoot cost first); and flat threshold vs. per-category vs. per-vendor negotiated.
- **Current assumption:** per-vendor `roi_threshold` + `roi_basis` stored on `commission_agreements`, **set by the PR/Ops team at approval**; default basis = `attributed_revenue`. (Seed shows both: e.g. Crystal Ballroom ROI-reached → billable; Marassi pre-ROI → not billable; Lamsa uses `marketing_spend_recovered`.)
- **Owner:** Commercial + PR / Ops.

## 4. Vendor tier management
- **Decision:** Will there be vendor tiers (e.g. Standard / Verified / Premium), and do they change commission rate, placement, or ROI terms?
- **Options:** single tier *(MVP)* vs. multi-tier with differentiated `commission_rate`, placement priority, or ROI terms.
- **Current assumption:** single `commission_rate` (default `3.00`) per agreement. `verification_status` and `is_featured` already exist as **hooks** for future tiering without a schema change.
- **Owner:** Commercial.

## Why these are low-risk to finalise late
The schema and the commission engine are intentionally **parameterised per vendor** — rate, threshold, basis, and billing month are all data, not code. Finalising the four decisions above is a matter of setting policy + onboarding defaults, and (for tiers/subscriptions/featured-ads) picking items already scoped in the **Next-Level Features Roadmap (Deliverable 7 — Monetisation)**. None requires reworking the data model or API.

| Decision | Owner | Needed by | Build impact if changed |
|---|---|---|---|
| Pricing structure | Commercial | Pre-launch | Low (add billing for tiers/ads later) |
| Commission timing/trigger | Finance | Pre-launch | Low (observer + invoice job are config-driven) |
| ROI threshold basis & value | Commercial + PR | Per-vendor at onboarding | None (already per-agreement) |
| Vendor tiering | Commercial | Post-MVP ok | Low (hooks exist) |
