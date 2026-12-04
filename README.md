# Farahna

Farahna is an Arabic/English wedding-services marketplace focused on Mansoura. The repository contains a Laravel API, a Vue SPA, product specifications, seed data, and launch-planning material.

New to web development or Laravel? Start with [`BEGINNER_ARCHITECTURE_GUIDE.md`](BEGINNER_ARCHITECTURE_GUIDE.md), which explains the project classification, web/database fundamentals, every major workflow, and the security model.

## Repository layout

- `farahna/` — Laravel 13 API, migrations, seeders, and PHPUnit tests.
- `frontend/` — Vue 3, Vite, Pinia, Vue Router, Vue I18n, and Tailwind.
- `src/` and the numbered PDF/DOCX files — product, API, database, and UX specifications.
- `wedding_seed_data.sql` and `cleaned_egypt_wedding_data.json` — development data sources.

The legacy root-level Composer scaffold is intentionally excluded. `farahna/` is the authoritative backend application.

## Requirements

- PHP 8.3+
- Composer 2
- Node.js 20+
- PostgreSQL 17 for the Docker/production-parity path; SQLite is used by the automated test suite
- Redis and S3-compatible storage for the intended production configuration

## Backend setup

```bash
cd farahna
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Configure PostgreSQL, Redis, storage, mail/OTP delivery, and Paymob in `farahna/.env`. Blank Paymob credentials enable the local test-payment adapter; it must never be used as evidence of a production payment integration.

Run the backend checks with:

```bash
cd farahna
php artisan test
php vendor/bin/pint --test
```

## Frontend setup

```bash
cd frontend
npm install
copy .env.example .env.local
npm run dev
```

Vite proxies `/api` to `http://localhost:8000` in development. Demo data is disabled by default. To use explicit development-only preview data, set:

```dotenv
VITE_ENABLE_DEMO_DATA=true
```

Production builds never fall back to mock marketplace data.

Run the frontend checks with:

```bash
cd frontend
npm run lint
npm run build
```

## Implemented safety-critical workflows

- Canonical email and Egyptian phone normalization.
- Role/capability middleware, active-account checks, and cross-tenant authorization tests.
- Immutable quote versions, expiring availability holds, and booking snapshots.
- Paymob HMAC verification, webhook event storage, replay protection, payment-fact validation, refunds, and a balanced financial ledger.
- Participant-scoped conversations, support tickets, booking disputes, and verified reviews.
- Private vendor-media storage and authorized delivery.

## Remaining launch work

Production deployment still requires CI/CD, production-like PostgreSQL concurrency tests, Paymob sandbox exercises, realtime broadcasting, upload malware scanning, monitoring, backup/restore drills, accessibility/RTL testing, and final Egyptian legal/accounting decisions.

Never commit `.env` files, SQLite databases, dependency directories, generated builds, or provider credentials.
