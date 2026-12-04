# Farahna button and control audit

Audit date: 8 September 2026  
Stack: Vue 3 SPA, Laravel API, MySQL 8, Microsoft Edge through Playwright

## Verdict

The control audit is complete enough to support a repair sprint, but the product is **not release-ready**. The browser suite has no unexpected failures, yet it deliberately preserves 12 reproducible product failures as expected failures. One is a high-priority security defect: dispute evidence is downloadable while its malware-scan state is still `pending`.

The audit statically inventoried 154 `<button>` / `<BaseButton>` declarations across the Vue source. A clean, serial run executed all 43 end-to-end scenarios against a freshly migrated and deterministically seeded MySQL database. Result:

- 43 browser scenarios executed.
- 31 healthy scenarios passed.
- 12 known product defects reproduced as expected failures.
- 0 unexpected browser failures, 0 flaky results, and 0 skipped scenarios in the clean 43-scenario run.
- 106 Laravel tests: 105 passed, one intentional SQLite concurrency skip, 636 assertions.
- Production frontend build passed: 148 modules transformed.
- ESLint completed with 0 errors and 2,693 existing formatting/style warnings.

Playwright's final clean-run artifacts are `frontend/playwright-report/index.html` and `frontend/test-results/button-audit.json`.

## Dynamically exercised controls

| Area | Exercised behavior |
| --- | --- |
| Public marketplace | Header/footer navigation, language toggle, hero search, categories, discovery sort, grid/map modes, compare add/remove/clear/open, shortlist share, vendor profile navigation |
| Authentication | Sign-in/register modes, customer/vendor role selection, client validation, registration, email verification/resend/change, logout, forgot/reset/resend, both recovery Back controls, phone/SMS/WhatsApp modes, OTP send/resend/change/verify, invalid credentials |
| Customer | Dashboard sections, notification open/read-all, profile and per-channel preferences, refresh controls, conversation selection/send, support create/cancel/select/reply, favourite add/remove, vendor contact/share/inquiry/package/availability controls, all inquiry wizard controls, review publish/cancel, dispute create/filter/select/evidence/decision paths, quote review/close/cancel/accept, deposit dismiss/confirm |
| Vendor | Overview View all/Open, every dashboard section, profile save/restore/preview, media upload/set-cover/delete and cancel guard, package/service tab/create/save/archive, calendar create/close/month navigation/edit/delete, inquiry status/decline/quote/new-version/filter/WhatsApp, booking complete/cancel/filter, review response, trial/renew/cancel/settle, paid and plan-credit promotions |
| Admin | Onboarding approve/reject, vendor search/filter/feature/unfeature/suspend/restore, media preview/approve/reject, promotion approve/reject, appeal lift/reject, review validation/hide/republish, dispute selection/filter/decision, support selection/filter/priority/status/internal reply, every implemented dashboard section |
| Cross-cutting | Protected conversation absent before payment and created after settlement, notification page 2 and individual read/action navigation, claim search/back/validation/OTP/submit/console |

## Reproducible defects

| ID | Priority | Control and observed result | Expected result / recommended repair |
| --- | --- | --- | --- |
| BTN-01 | High, security | Clicking pending dispute evidence downloads it with HTTP 200. | Quarantine uploads and allow `evidenceContent` only when `scan_status=clean`; return 423/404 while pending and reject infected files. |
| BTN-02 | High | Customer inquiry list returns MySQL 500 after a quote exists (`quote_id` is ambiguous in the latest-version relation). | Qualify columns in the `Quote::latestVersion()` aggregate/eager-load query and keep the MySQL regression test. |
| BTN-03 | High | A correct OTP for a brand-new phone creates a default `pending` user, then rejects that same user with 403 `ACCOUNT_INACTIVE`. | Make the verified-phone creation policy explicit: create an active customer with `phone_verified_at`, or route the new account through a real activation screen before offering sign-in. |
| BTN-04 | High | The only dashboard section navigation is hidden below the `lg` breakpoint. | Add an accessible mobile menu/tab selector and test keyboard/focus behavior at 390 px. |
| BTN-05 | High | Home sends `featured=true` as a query-string value; Laravel rejects it as a boolean and `Promise.all` blanks both categories and vendors. | Send `1`, normalize booleans server-side, and load independent home blocks with `Promise.allSettled`. |
| BTN-06 | Medium | Save favourite returns MySQL 500 because Eloquent writes `updated_at`, but the table has only `created_at`. | Add `updated_at` in a migration or set `public $timestamps = false` and assign `created_at` deliberately. |
| BTN-07 | Medium | Add evidence clears the input before copying its live `FileList`, so no upload request is sent. | Copy files first (`Array.from(event.target.files)`), then clear the input and upload the copied array. |
| BTN-08 | Medium | Customer Disputes initially sends `status=` and receives HTTP 422. | Omit empty query parameters or teach the request validator to treat empty as “all.” |
| BTN-09 | Medium | Inquiry Continue advances from the details step with missing/invalid data and accepts repeated rapid clicks. | Validate each step before incrementing and add an in-flight/transition guard. |
| BTN-10 | Medium | Default `/halls` sends `q=` and receives HTTP 422. | Remove empty `q` from discovery parameters or accept nullable search text on the API. |
| BTN-11 | Medium | Language selection resets after full navigation/reload. | Persist locale, initialize i18n from the authenticated profile or local storage, and keep document language/direction synchronized. |
| BTN-12 | Incomplete scope | Admin Campaigns and Reports buttons open placeholder copy rather than working features. | Hide them behind a feature flag until their authoritative APIs and views exist, or implement the promised modules. |

An additional claim-page defect was confirmed inside a passing scenario: its initial empty `q` search returns HTTP 422, and overlapping searches can overwrite newer results. Apply the same empty-parameter repair as BTN-10 and cancel or generation-guard stale requests.

## Security and performance assessment

Controls that passed the audit enforce authenticated role/capability boundaries, use protected payment before opening a customer/vendor conversation, preserve payment and inquiry idempotency, require paid or credited promotions before moderation, keep private media behind owner/admin endpoints, and apply per-user/per-object communication throttles. Laravel feature tests also cover the outbox, billing lifecycle, support/internal-note separation, moderation, notification preferences, and calendar concurrency.

Remaining OWASP-basics work:

1. Fix BTN-01 before any public pilot; uploaded evidence is untrusted content.
2. Keep `APP_DEBUG=false` outside local development and use a non-placeholder `APP_KEY`; the final audit server verified generic errors with debug disabled.
3. Add browser authorization-negative cases for every download/action route, not just happy-path role tests.
4. Exercise real provider signature validation and failure/retry behavior in a staging environment; this audit used local test settlement and array mail.
5. Add CSP, security-header, dependency-audit, and file-content scanning checks to CI if they are not already handled at the reverse proxy/platform layer.

Performance observations:

- Home's all-or-nothing `Promise.all` turns one validation failure into a blank page; independent loading improves both resilience and perceived performance.
- Quote-state inquiry 500s remount the dashboard and can discard an early notification click; fixing BTN-02 removes this secondary UI race.
- Notification pagination works against 22 rows. The production build's largest emitted JavaScript chunks were about 245 kB and 159 kB before gzip; route-level splitting already exists, but the discovery/map chunk is the first candidate for further lazy loading.
- ESLint's 2,693 warnings do not block runtime, but the volume hides new warnings. Ratchet the warning budget down by directory instead of auto-fixing the entire UI in one risky change.

## Explicit dynamic-coverage limits

These controls were inventoried and their handlers reviewed, but were not activated because the seeded dataset did not exceed their page sizes:

- Messages: Load more conversations and Load older messages.
- Support: Load more tickets and Load older comments.
- Moderation: Previous and Next page.
- Vendor administration: Previous and Next page.

The notification Load older control **was** activated and passed. Disabled Previous/Next controls were rendered where applicable. A later pagination-volume fixture should click all eight remaining state-gated controls.

Three demo-login buttons are intentionally unreachable because `demoAuthEnabled` is false. `src/components/dashboard/ReviewsPanel.vue` is not mounted anywhere, so its Reply button is dead code rather than a testable product control. PR-agent-only capability combinations also need a dedicated seeded account; the shared admin components were exercised as an administrator.

External WhatsApp/share windows were intercepted and their target URLs verified. Paymob, email, SMS, and WhatsApp provider delivery were not sent to real third parties.

## Test infrastructure added

- `frontend/playwright.config.js`
- `frontend/tests/e2e/helpers.js`
- `frontend/tests/e2e/public-buttons.spec.js`
- `frontend/tests/e2e/auth-buttons.spec.js`
- `frontend/tests/e2e/customer-buttons.spec.js`
- `frontend/tests/e2e/payment-buttons.spec.js`
- `frontend/tests/e2e/staff-buttons.spec.js`
- `farahna/database/seeders/ButtonAuditSeeder.php`
- `farahna/config/cache.php` now accepts optional `CACHE_FILE_PATH` and `CACHE_FILE_LOCK_PATH` values, preserving the existing default while allowing isolated persistent OTP/throttle state in test runs.

The in-app browser bridge was unavailable on this host, so the same browser-level audit was run through local Playwright using the installed Microsoft Edge channel.

## Reproduction

Use a disposable database only:

```powershell
cd farahna
php artisan migrate:fresh --seed --force
php artisan db:seed --class=ButtonAuditSeeder --force

cd ..\frontend
$env:PLAYWRIGHT_CHANNEL='msedge'
npm run test:e2e
```

Set the backend to `APP_ENV=testing`, `APP_DEBUG=false`, a valid `APP_KEY`, the disposable MySQL database, `QUEUE_CONNECTION=sync`, `OTP_EXPOSE_DEV_CODE=true`, and an isolated absolute `CACHE_FILE_PATH` before starting `php artisan serve`.
