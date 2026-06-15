---
title: "Farahna — Wedding Services Marketplace"
subtitle: "Deliverable 1 of 7 · UI/UX Design & Figma Specifications · MVP v1.0 · June 2026"
---

# 1. Introduction

This document is the complete UI/UX specification for **Farahna** (working title), a four-category wedding services marketplace for the Egyptian market connecting couples with **wedding halls, makeup artists, photographers, and wedding dress stores**. It defines the design language, design system, component library, every core screen and user flow, responsive behaviour, accessibility requirements, and the Figma file structure plus developer-handoff workflow needed to convert designs into Vue 3 components.

The specification is written to be handed directly to a product designer to build the Figma file and to front-end engineers to implement against. Where a value matters for engineering (spacing, colour, type, breakpoints), an exact token is given.

## 1.1 Design principles

1. **Trust before transaction.** A wedding is the highest-stakes purchase most couples make. Every screen must surface credibility signals — verified badges, real photos, reviews, transparent pricing — above persuasion.
2. **Show, don't tell.** Vendors sell on visuals. Imagery is the hero; chrome recedes. Galleries are large, fast, and edge-to-edge on mobile.
3. **Bilingual by default (Arabic + English, RTL/LTR).** The product is Arabic-first with full English support. Every component must mirror correctly in RTL. This is a system-level constraint, not a late add-on (see §9.4).
4. **Decisions need comparison.** Couples shortlist 3–5 vendors per category. Favourites, side-by-side comparison, and persistent filters are first-class.
5. **One-thumb mobile.** ~75% of traffic is expected on mobile. Primary actions sit in the thumb zone; discovery works without a keyboard.
6. **Calm, elegant, not "techy".** The aesthetic is editorial and warm (think a refined wedding magazine), never a dense SaaS dashboard — except in the admin/vendor tooling, which is utilitarian on purpose.

# 2. Brand & visual language

| Attribute | Direction |
|---|---|
| Personality | Elegant, warm, trustworthy, celebratory, calm |
| Visual metaphor | Editorial wedding magazine meets clean utility |
| Photography | Real venues/work only on profiles; warm, natural light; no heavy filters |
| Tone of voice | Friendly, concise, reassuring; bilingual AR/EN parity |
| Do | Generous whitespace, large imagery, soft shadows, rounded geometry |
| Don't | Stock-clipart icons, harsh pure-black text, cramped tables on customer-facing screens |

# 3. Design system

## 3.1 Colour palette

The palette pairs a refined berry/burgundy primary (celebration, romance) with a warm blush secondary and a disciplined neutral ramp. All foreground/background pairings listed as "AA" meet WCAG 2.2 contrast ≥ 4.5:1 for body text (≥ 3:1 for large text/UI).

**Brand**

| Token | Hex | Usage | Notes |
|---|---|---|---|
| `color.primary.900` | `#5E1B30` | Pressed states, deep accents | |
| `color.primary.700` | `#8A2846` | Primary buttons, links, active nav | Brand core |
| `color.primary.500` | `#B0476A` | Hover, secondary emphasis | |
| `color.primary.100` | `#F6E4EB` | Tints, selected chip background | |
| `color.primary.050` | `#FBF3F6` | Section backgrounds | |
| `color.secondary.500` | `#C9A227` | Gold accent — "Featured", premium tier | Use sparingly |
| `color.secondary.100` | `#F7EFD2` | Gold tint badges | |

**Neutrals**

| Token | Hex | Usage |
|---|---|---|
| `color.ink.900` | `#1B1B1F` | Headings |
| `color.ink.700` | `#2B2B30` | Body text (AA on white) |
| `color.ink.500` | `#5B5B66` | Secondary text, captions |
| `color.ink.300` | `#9AA0A6` | Disabled text, placeholders |
| `color.line.200` | `#E6E1E5` | Borders, dividers |
| `color.surface.100` | `#FFFFFF` | Cards, sheets |
| `color.surface.050` | `#FAF8F9` | App background |

**Semantic**

| Token | Hex | Usage |
|---|---|---|
| `color.success.600` | `#1F7A54` | Available, confirmed, paid |
| `color.warning.600` | `#9A6A1E` | Limited availability, pending |
| `color.danger.600` | `#B3261E` | Booked/unavailable, errors, destructive |
| `color.info.600` | `#2A6F97` | Informational, neutral status |

**Availability status colours** (used on venue/availability indicators): Available `#1F7A54` on `#E4F2EB`; Limited `#9A6A1E` on `#FaF1DD`; Booked `#B3261E` on `#FbE7E5`.

## 3.2 Typography

Two type families, each with an Arabic counterpart that shares visual weight so bilingual layouts stay balanced.

| Role | Latin (EN) | Arabic (AR) | Fallback |
|---|---|---|---|
| Display / Headings | Poppins | Tajawal | system-ui, sans-serif |
| Body / UI | Inter | Cairo | system-ui, sans-serif |
| Numeric / Code (internal) | Inter (tabular) | — | ui-monospace |

**Type scale** (base 16px, 1.250 major-third ratio; line-height tuned for AR diacritics):

| Token | Size / Line | Weight | Use |
|---|---|---|---|
| `display` | 40 / 48 | 700 | Marketing hero |
| `h1` | 32 / 40 | 700 | Page titles |
| `h2` | 26 / 34 | 600 | Section titles |
| `h3` | 21 / 30 | 600 | Card titles, subsections |
| `h4` | 18 / 26 | 600 | Group labels |
| `body-lg` | 17 / 28 | 400 | Lead paragraphs |
| `body` | 15 / 24 | 400 | Default body |
| `body-sm` | 13 / 20 | 400 | Captions, meta |
| `label` | 13 / 16 | 600 | Buttons, tags (uppercase off for AR) |
| `overline` | 11 / 16 | 600 | Eyebrows (LTR only) |

Rules: never set Arabic in all-caps; line-height for AR text is +2px vs Latin equivalents; min body size on mobile is 15px.

## 3.3 Spacing, grid & layout

- **Base unit:** 4px. Spacing scale: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80 (`space.1`…`space.20`).
- **Radii:** `radius.sm` 8, `radius.md` 12, `radius.lg` 16, `radius.xl` 24, `radius.pill` 999. Cards use `md`; buttons `pill` or `md` (consistent per app — buttons = `pill`).
- **Grid:** 12-column. Desktop gutter 24, margin 64; Tablet gutter 20, margin 32; Mobile 4-column, gutter 16, margin 16.
- **Container max-width:** 1200px content, 1320px full-bleed gallery.
- **Touch target:** minimum 44×44px.

## 3.4 Elevation

| Token | Shadow | Use |
|---|---|---|
| `elevation.0` | none | Flat surfaces |
| `elevation.1` | `0 1px 2px rgba(27,27,31,.06), 0 1px 3px rgba(27,27,31,.10)` | Cards |
| `elevation.2` | `0 4px 12px rgba(27,27,31,.10)` | Hover cards, dropdowns |
| `elevation.3` | `0 12px 32px rgba(27,27,31,.16)` | Modals, sheets |

## 3.5 Iconography & imagery

- **Icons:** Lucide (outline, 1.75px stroke), 24px default grid; 20px in dense UI. Custom category glyphs for hall/makeup/photo/dress.
- **Imagery:** 3:2 for cards, 16:9 for hero, 4:5 for portrait portfolio. Lazy-loaded, blur-up placeholder. Mandatory `alt` (bilingual). Watermark policy: none on customer side.
- **Empty-state illustration:** single line-art style, primary-100 wash.

# 4. Component library

Built as an atomic system: **Foundations → Atoms → Molecules → Organisms → Templates**. Every component is specified with variants, sizes, and states. States to design for all interactive components: `default, hover, focus-visible, active/pressed, disabled, loading, error, selected`.

## 4.1 Atoms

| Component | Variants | Sizes | Notes |
|---|---|---|---|
| Button | primary, secondary, tertiary/ghost, danger, icon | sm(32), md(40), lg(48) | Pill radius; loading spinner replaces label; full-width variant on mobile |
| Input (text) | default, with-prefix/suffix, search | md, lg | 1px `line.200` border, `primary.700` focus ring 2px |
| Select / Dropdown | single, multi, async | md | Mirrors in RTL; checkmark for multi |
| Textarea | default, counter | — | Inquiry message |
| Checkbox / Radio / Switch | — | sm, md | 44px hit area |
| Chip / Tag | filter (toggle), choice, status, removable | sm, md | Selected = `primary.100`/`primary.700` |
| Badge | featured(gold), verified(blue), new, count | — | Verified = shield icon |
| Rating stars | display, input | sm, md, lg | Half-star display; numeric beside |
| Avatar | image, initials | xs–xl | Vendor logo / user |
| Price display | from, range, per-person, per-hour | — | Currency = EGP, AR/EN numerals toggle |
| Availability dot | available, limited, booked | — | Colour + label, never colour-only |
| Skeleton | line, block, card | — | Loading states |
| Tooltip / Toast | info, success, warning, error | — | Toast auto-dismiss 4s |

## 4.2 Molecules

- **Search bar (hero):** category selector + location autocomplete + date (optional) + CTA. Collapses to a single tappable "Search venues near you" pill on mobile that opens a full-screen search sheet.
- **Filter bar / panel:** horizontal scrollable quick-filters + "All filters" opening a drawer (desktop) / bottom sheet (mobile). Category-aware (see §5.3).
- **Vendor card:** cover image (3:2, swipeable mini-gallery), favourite heart, category glyph, name, area, star rating + count, price-from, 1–2 highlight chips, availability dot. Featured cards get a gold ribbon.
- **Venue card (hall):** as vendor card plus capacity + setting-type chips overlaid.
- **Review item:** avatar, name, date, star rating, aspect mini-ratings, text, photos, vendor reply, "helpful" action.
- **Package/Tier card:** tier name, price, inclusions list, time-slot/day-type chips, "Request this" CTA.
- **Availability calendar cell:** date + status colour + price override hint.
- **Map pin & cluster:** price-label pin; selected state enlarges; cluster shows count.
- **Stat tile** (dashboards): label, value, delta, sparkline.

## 4.3 Organisms

- **Top navigation:** logo, category menu, location switcher, language toggle (AR/EN), search, favourites, auth/account. Sticky; condenses on scroll. Mobile: bottom tab bar (Home, Search, Favourites, Inquiries, Account).
- **Footer:** category links, cities, vendor sign-up CTA, about/help, language & currency, social.
- **Gallery / Lightbox:** masonry grid; full-screen swipeable lightbox with thumbnails, video support, pinch-zoom.
- **Vendor profile header:** cover, logo, name, verified/featured, rating, area + map link, primary CTAs (Inquire, WhatsApp, Save, Share).
- **Inquiry composer:** sticky panel (desktop) / sticky bottom CTA opening a sheet (mobile).
- **Comparison tray:** pinned bottom bar listing up to 4 saved vendors with "Compare" action.
- **Data table (admin):** sortable, filterable, bulk-action, pagination, row status pills.

## 4.4 Component documentation requirements (per component in Figma)

Each Figma component must ship with: variant matrix, all interactive states, RTL preview, anatomy/spacing redline, token bindings (colour/type/space as variables), usage do/don't, and a Code Connect snippet mapping to its Vue component (see §10).

# 5. Core user flows & screen specifications

Flows are grouped by persona: **Customer (C)**, **Vendor (V)**, **Admin/PR (A)**. Each screen lists layout, key components, and states (`empty / loading / error / success`).

## 5.1 C1 — Home / landing

- **Goal:** orient, search, build trust.
- **Layout (desktop):** hero with bilingual headline + hero search bar over a venue photo; "Browse by category" (4 large cards: Halls, Makeup, Photography, Dresses); "Featured this season" carousel; "Popular areas" (Cairo, New Cairo, Sheikh Zayed, 6th October, North Coast, Alexandria); "How Farahna works" (3 steps: Discover → Inquire → Celebrate); social proof (reviews count, vendor count); vendor sign-up banner; footer.
- **Mobile:** condensed hero with search pill; category cards 2×2; carousels horizontal-scroll.
- **States:** featured carousel skeletons on load.

## 5.2 C2 — Location-based discovery

- **Goal:** find vendors near a chosen place.
- **Layout:** split view — left results list (cards), right sticky map with price pins; toggle on mobile (List ⇄ Map). Location resolved via: GPS permission prompt, manual area autocomplete, or "draw on map"/radius slider. "Search this area" button appears on pan.
- **Key components:** filter bar, vendor/venue cards, map pins/clusters, sort dropdown (Recommended, Nearest, Top-rated, Price ↑/↓, Newest), result count, pagination/infinite scroll.
- **States:** *empty* ("No vendors in this area — expand radius / clear filters"); *loading* card skeletons + map shimmer; *error* retry banner; geolocation-denied fallback to default city.

## 5.3 C3 — Category browse & filtering

Filters are **category-aware**:

| Category | Filters |
|---|---|
| Halls | Area/radius, capacity range, setting type (beachfront, garden, indoor ballroom, rooftop, Nile-view, desert), price tier, day/evening, indoor/outdoor, parking, in-house catering, alcohol-served, availability on date |
| Makeup | Area, price range, services (bridal, engagement, henna), home-service/studio, experience years, rating, availability on date |
| Photography | Area, price range, style (classic, cinematic, documentary), team size, video/drone, album included, rating, availability |
| Dresses | Area, price range, rent vs buy, size range, designer/own-label, alterations, fitting-by-appointment, rating |

- **Common:** sort, "available on [date]" toggle, verified-only, featured-first.
- **Interaction:** filters update URL query (shareable, back-button safe), result count live; "Clear all"; applied-filter chips row.

## 5.4 C4 — Vendor profile: Wedding hall

The richest screen. Sections (sticky in-page nav: Overview · Spaces · Pricing · Availability · F&B · Reviews · Location):

1. **Header:** cover gallery, name, area, verified/featured, rating + count, CTAs (Inquire, WhatsApp, Save, Share).
2. **Key specs strip (scannable):** total area (m²), seated capacity, standing capacity, setting type, day/evening availability, parking.
3. **Spaces & setting:** description; indoor/outdoor area split; ceiling/setting type; furniture — **chairs count, tables count, furniture style**; **lighting options** (chandelier, uplighting, LED dancefloor, stage lighting) as chips; stage, sound system, bridal suite, AC, generator backup.
4. **Availability:** **current availability status** (Available / Limited / Booked) prominent; month calendar with day/evening slots colour-coded; "Check your date".
5. **Reservation tiers & pricing:** all tiers as Package cards (e.g., *Daytime Garden*, *Evening Ballroom*, *Full-day Royal*) with price, capacity included, time-slot, weekday/weekend, inclusions; clear "starting from EGP" and per-person notes.
6. **Food & beverage:** F&B packages (buffet/plated/cocktail/soft-drinks-only) with price-per-person, min persons, menu highlights, external-catering policy.
7. **Reviews:** aggregate + aspect ratings (venue, value, service, food), list, vendor replies, photos.
8. **Location & logistics:** map, address, parking/valet, nearby landmarks, capacity-to-area guidance.
9. **Similar venues** carousel.
- **States:** unavailable-date inline message; "request quote" if pricing hidden; gallery empty fallback.

## 5.5 C5 — Vendor profile: Makeup / Photographer / Dress store

Shared template, category-tuned (sticky nav: Portfolio · Services · Availability · Reviews · About · Location):

1. **Header:** same pattern as halls.
2. **Portfolio / gallery:** masonry, filterable by tag (bridal, engagement, henna / classic, cinematic / rental, couture); video reels for photographers; lightbox.
3. **Services & pricing:** service list with prices/price-type (fixed, per-hour, per-session, rent/buy); package/tier cards; add-ons.
4. **Availability calendar:** book-by-date; home-service toggle (makeup); appointment slots (dress fitting).
5. **Ratings & reviews:** aspect ratings tuned per category (e.g., punctuality, skill, value).
6. **About / credentials:** experience years, certifications, awards, team, languages, instagram embed.
7. **Contact & location:** map, area, phone/WhatsApp, hours.
- **Dress-specific:** rent vs buy toggle changes pricing & CTA; size availability; alteration policy.

## 5.6 C6 — Inquiry / booking flow

Multi-step, resumable, minimal friction (works pre-auth, auth required to submit):

1. **Step 1 — Details:** event type (wedding / engagement / henna / katb el-kitab), event date, time slot, guest count, area; pre-filled from filters.
2. **Step 2 — Choose package** (optional): pick a tier or "let the vendor advise".
3. **Step 3 — Contact & message:** name, phone (OTP-verified), optional budget range, free-text message; consent checkbox.
4. **Step 4 — Review & send:** summary; submit → success screen with inquiry reference, vendor response-time expectation, and "add to favourites / inquire with similar".
- **Confirmation booking** (when vendor accepts/quotes): deposit summary, status timeline, cancellation policy.
- **States:** date-unavailable warning with nearest open dates; OTP retry/resend; submission error preserves input; success with next-steps.

## 5.7 C7 — Auth

- Phone-first (OTP) + email/password + optional Google. Single combined login/register; progressive (only ask for more after first inquiry). Verified-phone badge on account.
- **States:** invalid OTP, resend countdown, account-exists merge, rate-limit notice.

## 5.8 C8 — Customer dashboard

Tabs: **Inquiries** (status: new/contacted/quoted/accepted), **Bookings** (upcoming/past, with timeline & docs), **Favourites** (by category, compare), **Reviews** (write/edit), **Profile & settings** (language, notifications). Empty states guide to discovery.

## 5.9 V1 — Vendor dashboard

Utilitarian, data-dense. Left nav: **Overview, Profile, Media, Packages & services, Availability, Inquiries, Bookings, Reviews, Marketing, Billing/Commission, Settings.**

- **Overview:** KPI tiles (profile views, inquiries, conversion, rating, ROI progress bar toward commission threshold), recent inquiries, tasks.
- **Profile editor:** category-specific forms (halls get specs/furniture/lighting/F&B; others get services/credentials); completeness meter; preview-as-customer.
- **Media manager:** drag-drop upload, reorder, set cover, tag, video links, moderation status.
- **Packages & services:** CRUD tiers/services with pricing, time-slots, inclusions, active toggle.
- **Availability:** calendar editor — set day/evening slots, block dates, price overrides, bulk-edit.
- **Inquiries/Bookings:** pipeline (kanban or table), reply, quote, accept/decline, mark converted; WhatsApp deep-link.
- **Reviews:** read, reply, report.
- **Marketing:** active campaigns/spotlights run by PR team, performance.
- **Billing/Commission:** ROI threshold, cumulative revenue, when 3% activates, commission statements, invoices.
- **States:** verification-pending banner gates publishing; incomplete-profile nudges.

## 5.10 A1 — Admin / PR dashboard

Internal back-office. Left nav: **Dashboard, Vendor onboarding, Vendors, Listings moderation, Users, Inquiries/Bookings, Commission & ROI, Campaigns, Geography, Content, Reports, Settings & roles.**

- **Dashboard:** platform KPIs (GMV, vendors by status/category, inquiries, conversion, commission accrued), funnel, map heat.
- **Vendor onboarding (PR):** application queue, KYC/docs review, approve/reject with reason, assign category & area, schedule onboarding photoshoot, set ROI threshold & commission rate, status log.
- **Vendors:** searchable table, feature/suspend, edit, impersonate (audited).
- **Listings moderation:** media/review moderation queue, flagged content.
- **Commission & ROI:** per-vendor ROI progress, when 3% activates, commission records, generate/issue invoices, mark collected, waivers.
- **Campaigns:** create spotlights/social/photoshoot campaigns, assign owner, track cost & outcome.
- **Reports:** export CSV; revenue, vendor performance, area demand.
- **Roles:** admin vs PR-agent permissions.

# 6. Responsive specifications

**Breakpoints:** `xs <480`, `sm 480–767`, `md 768–1023` (tablet), `lg 1024–1439`, `xl ≥1440`.

| Region | Mobile (xs/sm) | Tablet (md) | Desktop (lg/xl) |
|---|---|---|---|
| Navigation | Bottom tab bar + top search | Top bar, collapsed menu | Full top bar |
| Discovery | List/Map toggle, full-screen map | 1-col list + peek map | Split list + sticky map |
| Card grid | 1 col | 2 col | 3–4 col |
| Filters | Bottom sheet | Drawer | Inline bar + drawer |
| Vendor profile | Stacked sections, sticky bottom "Inquire" | Two-column from §3 | Two-column + sticky inquiry panel |
| Inquiry | Full-screen steps | Modal steps | Right-side panel |
| Dashboards | Single column, collapsible nav | 2-col | Persistent left nav + content |
| Gallery | 1–2 col masonry, swipe lightbox | 3 col | 4 col + lightbox |

Rules: images responsive `srcset`; tables on customer side become stacked cards on mobile; sticky CTAs never cover content (safe-area insets); test at 320px min width.

# 7. Accessibility (WCAG 2.2 AA)

- **Contrast:** body ≥ 4.5:1, large/UI ≥ 3:1 (palette pre-validated). Status never colour-only — always icon + label.
- **Keyboard:** full operability, visible `focus-visible` ring (2px `primary.700`), logical order, skip-to-content, focus trap in modals/sheets, ESC closes.
- **Screen readers:** semantic landmarks, `aria-label` on icon buttons, live regions for filter results & toasts, alt text (bilingual) on all imagery, calendar with proper roles.
- **Targets & motion:** 44px min; respect `prefers-reduced-motion`; no autoplay audio.
- **Forms:** labels always visible, inline errors with `aria-describedby`, OTP inputs labelled.
- **RTL & i18n:** logical properties (`margin-inline`), mirrored icons (chevrons, back), Eastern/Western Arabic numeral option, locale-aware dates (Hijri optional display).
- **Acceptance:** automated (axe) zero criticals + manual keyboard/SR pass per screen.

# 8. Motion & interaction

- Durations: `fast 120ms`, `base 200ms`, `slow 320ms`; easing `cubic-bezier(.2,.0,.0,1)`.
- Patterns: card hover lift (elevation 1→2), sheet slide-up, lightbox fade+scale, skeleton shimmer, optimistic favourite toggle, toast slide-in. All gated by `prefers-reduced-motion`.

# 9. Figma file structure & organisation

## 9.1 Project & files

One Figma **project** "Farahna" containing four files:

1. **`Farahna — Foundations`** (library): colour/type/spacing/effect variables, icons, logos.
2. **`Farahna — Components`** (library): the component library (§4) with variants & Code Connect.
3. **`Farahna — Product`**: all screens/flows (§5), organised by persona.
4. **`Farahna — Flows & Prototype`**: clickable prototypes + FigJam user-flow maps.

Publish 1 & 2 as **team libraries**; 3 & 4 consume them.

## 9.2 Page structure (within `Product`)

`00 Cover` · `01 Foundations preview` · `02 Customer — Discovery` · `03 Customer — Profiles` · `04 Customer — Inquiry & Account` · `05 Vendor dashboard` · `06 Admin/PR` · `07 Responsive specs` · `08 Archive`.

## 9.3 Naming & organisation

- Frames: `C2 / Discovery / Map+List / Desktop` (Persona-step / Screen / Variant / Breakpoint).
- Components: `Button/Primary/Md`, `Card/Vendor`, slash-grouped for the assets panel.
- Use **Auto Layout everywhere**, constraints for resize, and **component properties** (boolean/variant/instance-swap/text) over detached copies.

## 9.4 Variables, modes & theming

- **Collections:** `Color`, `Typography`, `Spacing/Radius`, `Breakpoint`.
- **Modes:** `Color` → `Light` (+ `Dark` later); a separate **`Direction`** consideration handled via mirrored component variants + Auto Layout (Figma mirrors with RTL plugins / manual mirror components). Provide an **RTL preview** frame per key screen.
- Bind every component fill/text/space to a variable — no raw hex in `Product`. This is what makes the tokens export cleanly to code (§10).

## 9.5 Prototyping

Connect the core happy paths for usability testing: Home → Discovery → Filter → Hall profile → Inquiry → Success; and Vendor: Login → Overview → Edit availability. Use smart-animate sparingly.

# 10. Developer handoff & Figma connector workflow

This section is the "convert designs to development-ready components" playbook for the Vue 3 team.

## 10.1 Dev Mode handoff

- Engineers use **Figma Dev Mode**: inspect spacing/colour/type (already variable-bound), copy CSS/values, see redlines, and read the "Ready for dev" status per frame.
- Each screen frame carries a **dev-ready** section annotation: linked user story ID (Deliverable 4), API endpoints (Deliverable 3), and edge/empty/error states.

## 10.2 Design tokens → code

- Export Figma **Variables** to **W3C Design Tokens JSON** (via the Variables REST API or Tokens Studio).
- Transform with **Style Dictionary** into: CSS custom properties (`:root{--color-primary-700:#8A2846}`), a Tailwind/Uno theme, and an SCSS map. Vue components consume CSS variables so re-theming needs no recompile.
- Token pipeline lives in the front-end repo (`/tokens` → `npm run build:tokens`), run in CI so design changes propagate via a tokens PR.

## 10.3 Figma MCP / connector for code generation

The team uses the **Figma MCP server / Dev Mode connector** to pull a selected frame or component into the IDE and scaffold Vue:

1. In Figma, select the component/frame and copy its link (`figma.com/design/:fileKey?node-id=:nodeId`).
2. From the IDE (with the Figma MCP connected), request the design context for that node — the connector returns structure, the bound variables, and a screenshot.
3. Generate a Vue 3 SFC scaffold (template + `<script setup>` + token-based styles), then refine against the component spec (§4).
4. Keep generation **component-scoped** (one component/frame at a time) for clean, reviewable output; assemble screens from generated components.

## 10.4 Code Connect (Figma ⇄ Vue components)

- Author **Code Connect** files mapping each Figma component to its real Vue component so Dev Mode shows the actual `<VendorCard :vendor="…" />` usage and prop-to-variant mapping instead of generic CSS.
- Maintain a mapping table (Figma node → Vue component path) checked into the repo; publish mappings so designers and engineers share one source of truth.

**Example Code Connect mapping (illustrative)**

| Figma component | Vue component | Key props ↔ variants |
|---|---|---|
| `Button/*` | `ui/BaseButton.vue` | `variant` (primary/secondary/ghost/danger), `size`, `loading`, `block` |
| `Card/Vendor` | `vendor/VendorCard.vue` | `vendor`, `featured`, `showAvailability` |
| `Card/Venue` | `vendor/VenueCard.vue` | `venue`, `featured` |
| `Filter/Bar` | `discovery/FilterBar.vue` | `category`, `:filters` |
| `Rating/Stars` | `ui/RatingStars.vue` | `value`, `editable`, `size` |
| `Availability/Calendar` | `vendor/AvailabilityCalendar.vue` | `:slots`, `editable` |

## 10.5 Asset export

- Icons as SVG sprite; logos SVG; photography served via the media CDN (Deliverable 6), not embedded. Export settings: SVG (icons/logos), PNG@2x only for raster mockups.

## 10.6 Definition of "design-ready for development"

A screen is dev-ready when: all elements use library components + variables; all states (empty/loading/error) exist; RTL preview present; annotations link the user story + endpoints; redlines/spacing verified; prototype path connected; and Code Connect exists for any new component introduced.

---

*End of Deliverable 1.*
