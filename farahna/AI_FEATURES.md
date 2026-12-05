# Farahna AI features — spec (v1, 2026-12-04)

Eight AI features for the Mansoura launch. Arabic (Egyptian dialect) first, English second.
Build order: **#1 planner, #4 inquiry replies**, then #2, #8, #5, #6, #7. **#3 try-on built 2026-12-04 with FASHN v1.6 on fal.ai** (hidden until `FAL_KEY` is set).

## Shared foundation

| Item | Decision |
|---|---|
| Text model | Claude via the official PHP SDK `anthropic-ai/sdk` (`^1.17`). Model from `AI_MODEL`, default `claude-opus-5-5`. Server-side refusal fallback (`fallbacks: "default"`) is on. |
| Key | `ANTHROPIC_API_KEY` in the server env only (`.env` / `.env.docker`). Never in the frontend, never committed. |
| No key / API down | Every feature has a deterministic fallback, so the site works with AI off. The response carries `ai: false` and the UI hides "AI" badges. |
| Code | `App\Services\Ai\AiClient` (one place that calls Claude, logs usage, enforces quotas) + one service per feature. Routes under `/api/v1/ai/*` and `/api/v1/vendor/ai/*`. |
| Quotas | Per-user and per-IP daily caps in cache (`AI_DAILY_LIMIT_GUEST`, `AI_DAILY_LIMIT_USER`, `AI_DAILY_LIMIT_VENDOR`) + Laravel `throttle`. A global kill switch: `AI_ENABLED=false`. |
| Logging | `ai_usage_logs` table: feature, user, vendor, model, input/output tokens, estimated cost (USD), latency, ok/error. No prompt bodies are stored (privacy). |
| Safety | Claude only sees public listing data and what the user typed. Contact details, phone numbers and payment data are never sent. Structured outputs (JSON schema) for every machine-read answer. |
| Cost basis | Claude Opus 5.5: $4 / 1M input, $20 / 1M output. Switching `AI_MODEL` to `claude-haiku-5-5` ($0.10 / $0.50) cuts cost ~40x if quality holds — owner's call. |

## 1. AI wedding planner chat (customer, P0)

- **Scope**: chat in Egyptian Arabic (or English) that collects budget, guests, date, district and wanted categories, then returns a shortlist of real Farahna vendors and an EGP cost breakdown.
- **UX**: "خطّطي فرحك" page `/planner` + a CTA on the home page. Left: chat. Right (stacked on mobile): the brief (editable chips), the budget split bars, and shortlist cards with "Inquire" and "Compare". Works logged-out.
- **How it works**: each turn sends `{messages, brief}`. Claude returns structured JSON `{reply, brief}` (brief = updated budget/guests/date/district/categories). The server then runs the **deterministic** budget splitter (#2) and a vendor query (active vendors in the district, price within the category allowance, capacity ≥ guests for halls, available on the date when known) and returns the shortlist. Claude never invents vendors.
- **API**: `POST /api/v1/ai/planner` → `{ai, reply, brief, breakdown[], shortlist[]}`. Throttle 20/min, daily cap.
- **Fallback**: no key → a scripted assistant asks the missing brief fields in Arabic and still returns breakdown + shortlist.
- **Cost**: ~2.5k input + 0.5k output per turn ≈ **$0.02/turn**; a 6-turn session ≈ $0.12.
- **Monetization**: shortlist feeds inquiries (commission on confirmed bookings). Later: one clearly-labelled "Sponsored" slot for promoted vendors.

## 2. Smart budget splitter (customer, P1)

- **Scope**: split a total EGP budget across hall, photography, makeup, dress, plus "other" (DJ/zaffa, cake, invitations, katb el-ketab, henna) using Mansoura defaults, adjusted by guest count and which categories the couple needs. Shows each allowance against real Farahna price ranges ("3 halls fit this").
- **UX**: a card inside the planner, also a standalone section on `/planner`. Sliders to rebalance; totals always sum to the budget.
- **API**: `POST /api/v1/ai/budget` `{budget, guests, categories[]}` → `{breakdown[{category, pct, amount, vendors_in_range}], warnings[]}`.
- **AI**: none needed — rule-based and instant. Claude is only used inside #1 to explain it in words.
- **Cost**: $0. **Monetization**: drives discovery traffic per category.

## 3. Dress virtual try-on (customer, P2 — built, switched off for launch)

- **Launch status (2026-12-05)**: hidden behind `TRYON_ENABLED` (default `false`) because the fal account could not be topped up. To turn it on: add fal credit, set `TRYON_ENABLED=true` with `FAL_KEY` in `.env.docker`, restart app and queue.

- **Scope**: bride uploads a full-length photo, picks a dress from a dress store's gallery, gets a preview image.
- **Proposed provider**: **FASHN Try-On v1.6 via fal.ai** (~**$0.075/image**, pay per use, no monthly fee). Alternative: Bria try-on on fal (~$0.04/image, less faithful on lace/patterns). Long bridal gowns are harder than everyday clothes, so we pilot with 2–3 dress stores first.
- **Privacy (original plan)**: superseded by the built version below, which never stores the photo at all.
- **API (built)**: `POST /api/v1/ai/try-on` (auth, customer, multipart) `{person_image, media_id, consent}` → `{image, remaining}`. `media_id` must be an approved photo of a public dress-category vendor. `FAL_KEY` in env (no key → 503 `not_configured`, and the button is hidden via `GET /ai/status` → `try_on`). Daily cap `TRYON_DAILY_LIMIT` (3). Provider timeout 50s to stay under the 60s nginx/PHP limit.
- **Privacy (built)**: the customer photo is sent to fal as an inline data URI with `sync_mode: true`, so fal does not keep it in request history; Farahna stores neither the photo nor the result (no deletion job needed). Explicit consent checkbox names fal.ai. Usage logged to `ai_usage_logs` as `try_on` at $0.075.
- **UI (built)**: "✦ Try it on" card on dress vendor pages with uploaded photos → modal (pick dress, upload photo, consent, result + save). Tests: tests/Feature/AiTryOnTest.php.
- **Monetization**: free 3/day for customers; dress stores pay for try-on on their listing in the Pro plan.
- **Status**: not built until the owner approves a paid provider.

## 4. Vendor inquiry auto-reply drafts (vendor, P0)

- **Scope**: on each inquiry in the vendor console, "اقترح رد" drafts a polite Arabic (or English) reply using the inquiry (date, guests, budget, event type, message) and the vendor's own packages/prices/availability. Vendor edits, then copies to WhatsApp or uses it as quote notes. Never auto-sent.
- **UX**: button per row in Inquiries → drawer with draft, tone picker (رسمي / ودود), language toggle, "Regenerate", "Copy", "Open WhatsApp".
- **API**: `POST /api/v1/vendor/ai/inquiries/{id}/reply` `{tone, language}` → `{ai, draft}`. Vendor must own the inquiry.
- **Fallback**: a filled Arabic template (greeting, date availability, matching package, call to action).
- **Cost**: ~1.5k in + 0.4k out ≈ **$0.014/draft**.
- **Monetization**: 20 drafts/month free; unlimited in paid plans.

## 5. Vendor listing writer + photo enhancer (vendor, P1)

- **Scope**: writes tagline + description (Arabic and English) from the vendor's category, district, prices, packages and a few bullet highlights they type. Photo enhancer improves uploads (auto levels, light sharpen, resize to 2000px, strip EXIF) in the browser before upload — free and private.
- **UX**: "اكتب لي الوصف" in Profile editor → preview both languages → "Use this" fills the form (vendor still presses Save). "Enhance" toggle in Media upload with before/after.
- **API**: `POST /api/v1/vendor/ai/listing` `{highlights, tone}` → `{ai, tagline_ar, tagline_en, description_ar, description_en}`.
- **Cost**: ~1k in + 0.8k out ≈ $0.02/listing. Enhancer $0.
- **Monetization**: better profiles convert better; listing writer is part of onboarding (free 3x), more in paid plans.

## 6. Review summaries + fake-review detection (customer + admin, P1)

- **Summary**: on vendor pages with ≥ 3 published reviews, "ملخص التقييمات": 2–3 sentences + pros/cons chips. Cached per vendor and regenerated only when the review count changes.
- **Fake-review detection**: every review gets a **risk score 0–100** from rules (no linked booking, account age < 2 days, burst of reviews for one vendor in 24h, near-duplicate text, extreme rating with very short text, reviewer reviewed many vendors in one day). When AI is on, admins can ask Claude for a second opinion on a flagged review (structured `{risk, reasons[]}`). Shown in the admin review moderation queue; nothing is auto-deleted.
- **API**: `GET /api/v1/vendors/{vendor}/reviews/summary` → `{ai, summary, pros[], cons[], based_on}`; admin review list gains `risk_score`, `risk_reasons`; `POST /api/v1/admin/reviews/{review}/ai-check`.
- **Fallback**: no summary block (rating breakdown still shows); risk score is rule-based anyway.
- **Cost**: ~$0.02 per summary refresh; ~$0.01 per admin check.
- **Monetization**: trust → conversion; "verified reviews" is a marketing point.

## 7. Vendor demand + pricing insights (vendor, P1)

- **Scope**: vendor console "Insights": profile views and inquiries by week (last 12 weeks), peak months asked about (from inquiry event dates), the vendor's price vs category peers in the same city (percentile), conversion vs category median, and 3 concrete tips.
- **How**: numbers come from SQL (events, inquiries, vendors). Claude only writes the tips from those numbers (structured `{tips[]}`); fallback tips are rule-based ("your starting price is above 80% of halls in Mansoura…").
- **API**: `GET /api/v1/vendor/ai/insights` → `{ai, period, views[], inquiries[], peak_months[], price_position, conversion, tips[]}`. Cached 6h per vendor.
- **Cost**: ~$0.015 per refresh, max 4/day/vendor.
- **Monetization**: basic charts free; tips + peer benchmark in paid plans (gate is a flag, off for launch).

## 8. Wedding timeline / checklist generator (customer, P1)

- **Scope**: from the wedding date (+ optional katb el-ketab and henna dates) builds a dated checklist: book hall (9–12 months), photographer, dress fittings, makeup trial, shabka/gold, invitations, katb el-ketab paperwork (ma'zoun, ID copies, medical certificate), henna night, zaffa, final payments. Each task links to the right Farahna category.
- **UX**: section on `/planner`; tick boxes saved in localStorage (no account needed); "Download .ics"/print later.
- **API**: `POST /api/v1/ai/timeline` `{wedding_date, katb_date?, henna_date?}` → `{tasks[{key, title_ar, title_en, due_date, category?, phase}]}`.
- **AI**: rule-based template (Egyptian customs encoded once). Claude is not needed for v1.
- **Cost**: $0. **Monetization**: return visits; each task deep-links to discovery.

## Out of scope for v1
Voice input, WhatsApp bot, auto-sending anything on a vendor's behalf, AI-generated images other than try-on.

## Provider switch (added 2026-12-04)

`AI_PROVIDER=anthropic` (default, Claude via the official SDK) or `AI_PROVIDER=gemini` (Google Gemini `generateContent` with `responseJsonSchema`, `GEMINI_API_KEY`, model `GEMINI_MODEL`, default `gemini-4-hydrogen`, then `GEMINI_FALLBACK_MODELS` when a model is busy or slow; all on Gemini's free tier). Same quotas, same fallbacks, same usage log. Gemini is meant for free testing; its Egyptian Arabic is weaker than Claude's, so compare before launch. Try-on is unaffected (always fal.ai). Tests: tests/Feature/AiGeminiProviderTest.php.
