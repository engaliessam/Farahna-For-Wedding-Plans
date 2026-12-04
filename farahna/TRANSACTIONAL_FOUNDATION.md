# Transactional foundation

This implementation uses PostgreSQL 17 for development and production parity, Redis for cache/queues, and SQLite only for isolated automated tests.

## Local services

1. Copy `.env.example` to `.env`, set a non-default `DB_PASSWORD`, and set `APP_KEY` to the output of `php artisan key:generate --show`. Compose intentionally refuses to start with an empty application key.
2. Start the complete stack with `docker compose up --build -d`.
3. Open `http://localhost:8080`. The application container runs migrations under a distributed migration lock before PHP-FPM starts.
4. Inspect startup with `docker compose ps` and `docker compose logs -f app backend frontend queue scheduler`.

The stack contains seven services: the Vue/Nginx public edge, Laravel Nginx, PHP-FPM, a queue worker, a scheduler, PostgreSQL, and Redis. Only the public edge, PostgreSQL development port, and Redis development port are published to the host. Override `APP_PORT`, `DB_PORT_FORWARD`, or `REDIS_PORT_FORWARD` if those ports are occupied.

For a production deployment, do not expose PostgreSQL or Redis publicly. Remove their `ports` entries through a production Compose override or place them behind managed private endpoints.

Do not use the checked-in `database/database.sqlite` for shared development or production. It cannot provide the concurrency behavior expected by booking holds and payment settlement.

## Enforced flow

1. A customer creates an inquiry.
2. The owning vendor posts an immutable version to `/api/v1/inquiries/{inquiry}/quotes`.
3. The customer accepts the latest unexpired version at `/api/v1/quote-versions/{id}/accept`.
4. The server locks the vendor row, rejects conflicting live holds/bookings, creates one expiring hold, and snapshots the quote into a pending booking.
5. The customer starts the payment while the hold is live.
6. A signature-verified, replay-safe Paymob webhook checks order, amount, and currency before atomically converting the hold and confirming the booking.

Direct client-created and manually confirmed bookings have been removed from the routes.

## Production notes

- Use managed PostgreSQL with automated backups, point-in-time recovery, connection pooling, TLS, and at least one tested restore before launch.
- Run migrations with a dedicated deployment identity. The application identity should not own the database or have schema-changing privileges.
- Use managed Redis with authentication/TLS and separate logical or physical instances for queues versus disposable cache at scale.
- Set Paymob, S3-compatible private storage, mail/SMS, and broadcasting credentials through a secret manager. The example uses local storage and the log mailer so a clean development install does not depend on optional AWS packages; install `league/flysystem-aws-s3-v3` before selecting the S3 disk.
- The `payment_webhook_events` table is an immutable provider inbox. Monitor `failed` events and reconcile them operationally.
- Expired holds are ignored by transactional queries immediately; the one-minute scheduler only performs cleanup.
