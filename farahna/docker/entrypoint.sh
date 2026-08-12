#!/bin/sh
set -eu

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache
    chmod -R u+rwX,g+rwX storage bootstrap/cache
fi

if [ "${WAIT_FOR_DATABASE:-true}" = "true" ]; then
    attempts=0
    until php -r 'new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' >/dev/null 2>&1; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 30 ]; then
            echo "PostgreSQL did not become ready after 60 seconds." >&2
            exit 1
        fi
        sleep 2
    done
fi

run_as_app() {
    if [ "$(id -u)" = "0" ]; then
        su-exec www-data "$@"
    else
        "$@"
    fi
}

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    run_as_app php artisan migrate --force --isolated
fi

if [ "$(id -u)" = "0" ] && [ "${1:-}" != "php-fpm" ]; then
    exec su-exec www-data "$@"
fi
exec "$@"
