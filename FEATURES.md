# Farahna — Feature Inventory

Every feature mapped to the file(s) that implement it. Paths are relative to
`Farahna-For-Wedding-Plans/`. Frontend = `frontend/src/…`, Backend = `farahna/…`.
Tell me a code (e.g. "edit A4") and I'll make the change.

---

## A. Discovery & browsing (public)

- **A1 — Landing page** (serif hero, search, category chips, featured, popular areas, how-it-works).
  Edit: `frontend/src/views/HomeView.vue`, `components/home/HeroSearch.vue`, `CategoryCard.vue`, `HowItWorks.vue`
- **A2 — Category discovery** (filter by category, sort, Grid/Map toggle, results count).
  Edit: `frontend/src/views/DiscoveryView.vue`, `components/discovery/FilterBar.vue`, `stores/discovery.js` · Backend: `VendorController@index`, route `GET /vendors`
- **A3 — Vendor card** (Popular/Verified badges, gold rating, price block, compare ＋).
  Edit: `frontend/src/components/vendor/VendorCard.vue`
- **A4 — Vendor profile** (cover, key specs, services/packages, F&B, reviews, trust strip, Inquire/WhatsApp/Save/Share).
  Edit: `frontend/src/views/VendorProfileView.vue`, `components/vendor/PackageCard.vue` · Backend: `VendorController@show`
- **A5 — Hero search box** (currently routes to discovery; text query not yet filtered).
  Edit: `frontend/src/components/home/HeroSearch.vue`
- **A6 — Map view** (decorative pins; no real geocoordinates yet).
  Edit: `frontend/src/components/discovery/MapPanel.vue`

## B. Inquiry → booking → payment

- **B1 — Inquiry flow** (4-step modal: details → package → contact → success, WhatsApp handoff, deposit note).
  Edit: `frontend/src/components/inquiry/InquiryFlow.vue` · Backend: `InquiryController@store`, `app/Http/Requests/StoreInquiryRequest.php`
- **B2 — Vendor WhatsApp notification** on new inquiry.
  Edit: Backend `app/Services/Notifier.php`, `InquiryController@store`
- **B3 — Convert inquiry → booking** ("Book" action, prompts the agreed total).
  Edit: `frontend/src/components/dashboard/InquiriesPanel.vue` · Backend: `BookingController@store`
- **B4 — Booking lifecycle** (Confirm → Mark completed → commission/ROI fires).
  Edit: `frontend/src/components/dashboard/BookingsPanel.vue` · Backend: `BookingController`, `app/Observers/BookingObserver.php`
- **B5 — Payments / Pay deposit** (Paymob + test mode; deposit or full).
  Edit: `frontend/src/views/CustomerDashboard.vue` (Bookings tab) · Backend: `PaymentController.php`, `app/Services/PaymentService.php` · see `PAYMENTS.md`

## C. Compare, favourites, sharing

- **C1 — Compare** (up to 4, floating bar, side-by-side table, best-value/top-rated highlights).
  Edit: `frontend/src/stores/compare.js`, `components/compare/CompareBar.vue`, `views/CompareView.vue`
- **C2 — Favourites** (Save, persists in localStorage).
  Edit: `frontend/src/stores/favourites.js` (used by `VendorProfileView.vue`, `CustomerDashboard.vue`)
- **C3 — Shareable links + shortlists** (Share a vendor; Share a compare shortlist via `/compare?v=…`).
  Edit: `frontend/src/lib/share.js`, `views/VendorProfileView.vue`, `views/CompareView.vue`

## D. Auth & accounts

- **D1 — Login / register** (email+password, role customer/vendor, validation, demo logins).
  Edit: `frontend/src/views/AuthView.vue`, `stores/auth.js` · Backend: `AuthController@register/@login`
- **D2 — Phone OTP** (SMS/WhatsApp; dev code in local).
  Edit: `frontend/src/views/AuthView.vue` (Phone tab) · Backend: `AuthController@otpRequest/@otpVerify`, `app/Services/OtpSender.php` · see `AUTH_OTP.md`
- **D3 — Role routing + guards.**
  Edit: `frontend/src/router/index.js`, `stores/auth.js`
- **D4 — Customer account** (My inquiries, Bookings, Favourites, Reviews, Profile & settings).
  Edit: `frontend/src/views/CustomerDashboard.vue`, `components/dashboard/CustomerProfileForm.vue`
- **D5 — Top nav** (brand mark, Discover/Compare, language toggle, auth state).
  Edit: `frontend/src/components/layout/TheNav.vue`
- **D6 — Footer.** Edit: `frontend/src/components/layout/TheFooter.vue`
- **D7 — Language / RTL (Arabic/English).** Edit: `frontend/src/i18n/index.js`, `assets/tokens.css` (`[lang="ar"]`)

## E. Vendor console

- **E1 — Overview** (KPIs, ROI progress bar, recent inquiries, "Claim your business" banner).
  Edit: `frontend/src/views/VendorDashboard.vue` · Backend: `VendorConsoleController@overview`
- **E2 — Profile editor.** Edit: `frontend/src/components/dashboard/ProfileEditor.vue` · Backend: `@updateProfile`
- **E3 — Media manager** (upload tiles, set cover, delete — demo/local).
  Edit: `frontend/src/components/dashboard/MediaManager.vue`
- **E4 — Packages & services editor.** Edit: `frontend/src/components/dashboard/PackagesEditor.vue`
- **E5 — Availability calendar** (month nav, click slots to cycle status).
  Edit: `frontend/src/components/dashboard/AvailabilityCalendar.vue`
- **E6 — Inquiries pipeline** (Quote / WhatsApp / Book).
  Edit: `frontend/src/components/dashboard/InquiriesPanel.vue` · Backend: `@inquiries/@updateInquiry`
- **E7 — Bookings** (Confirm / Mark completed). Edit: `frontend/src/components/dashboard/BookingsPanel.vue`
- **E8 — Reviews.** Edit: `frontend/src/components/dashboard/ReviewsPanel.vue`
- **E9 — Billing & commission/ROI.** Edit: `frontend/src/components/dashboard/BillingPanel.vue` · Backend: `@billing`
- **E10 — Claim your business** (search unclaimed leads → claim → pending verify).
  Edit: `frontend/src/views/ClaimView.vue` · Backend: `VendorConsoleController@claimable/@claim`

## F. Admin / PR console

- **F1 — Dashboard** (KPIs, vendors-by-category, onboarding queue, conversion funnel).
  Edit: `frontend/src/views/AdminDashboard.vue` · Backend: `AdminController@dashboard`, `EventController@funnel`
- **F2 — Vendor onboarding** (Approve / Reject → persists).
  Edit: `frontend/src/views/AdminDashboard.vue` · Backend: `AdminController@approveVendor/@rejectVendor`
- **F3 — All vendors** (search, Feature/Unfeature, Suspend/Restore → persists).
  Edit: `frontend/src/components/dashboard/VendorsPanel.vue` · Backend: `AdminController@vendors/@toggleFeature/@toggleSuspend`
- **F4 — Moderation** (media queue + flagged reviews; local state).
  Edit: `frontend/src/components/dashboard/ModerationPanel.vue`
- **F5 — Placeholder tabs** (Commission & ROI / Campaigns / Reports).
  Edit: `frontend/src/views/AdminDashboard.vue`

## G. Trust & safety

- **G1 — Verified-vendor badge** (set by admin approval). Edit: `VendorCard.vue`, `VendorProfileView.vue` · Backend: `app/Http/Resources/VendorResource.php`, `AdminController@approveVendor`
- **G2 — Booking-gated reviews + "Verified booking" tag.** Edit: Backend `ReviewController@store`; Frontend `VendorProfileView.vue`
- **G3 — Deposit-protection messaging.** Edit: `VendorProfileView.vue` (trust strip), `InquiryFlow.vue`

## H. Platform / cross-cutting

- **H1 — Analytics events + funnel** (vendor_view, inquiry_started/submitted…).
  Edit: `frontend/src/lib/analytics.js` · Backend: `EventController.php`, `app/Models/Event.php` (events fired in `VendorProfileView`, `DiscoveryView`, `InquiryFlow`)
- **H2 — Commission & ROI engine.** Edit: `app/Observers/BookingObserver.php`, `app/Providers/AppServiceProvider.php`
- **H3 — Toasts.** Edit: `frontend/src/lib/toast.js`, `components/ui/ToastHost.vue`
- **H4 — Theme / design tokens (blush).** Edit: `frontend/src/assets/tokens.css`, `frontend/tailwind.config.js`, `frontend/index.html` (fonts) · see `BRAND.md`
- **H5 — API client + offline fallback.** Edit: `frontend/src/services/api.js`, `services/data.js`
- **H6 — Icon set.** Edit: `frontend/src/components/ui/SvgIcon.vue`

## I. Data & tooling

- **I1 — Google Places halls importer.** Edit: `app/Console/Commands/ImportHalls.php`, `app/Services/GooglePlacesImporter.php` · see `IMPORT_LEADS.md`
- **I2 — Seed / test data.** Edit: `farahna/database/seeders/wedding_seed_data.sql`, `DatabaseSeeder.php`
- **I3 — Frontend mock/offline data.** Edit: `frontend/src/data/mock.js`, `data/dashboard.js`, `data/images.js`

## J. Config

- **J1 — API routes** (the whole surface). Edit: `farahna/routes/api.php`
- **J2 — Third-party config** (Google, WhatsApp, SMS, Paymob). Edit: `farahna/config/services.php`, `farahna/.env`
- **J3 — Commission model decisions** (rates, ROI). See `COMMISSION_MODEL_DECISIONS.md`; logic in `BookingObserver.php`
