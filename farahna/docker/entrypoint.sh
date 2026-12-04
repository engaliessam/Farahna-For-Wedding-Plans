#!/bin/sh
set -eu

umask 0002

is_true() {
    case "${1:-}" in
        1|true|TRUE|yes|YES|on|ON) return 0 ;;
        *) return 1 ;;
    esac
}

load_secret() {
    variable_name="$1"
    file_variable_name="$2"
    current_value="$(printenv "$variable_name" 2>/dev/null || true)"

    # Explicit environment values are the operator override. The *_FILE
    # convention supplies a value only when its direct variable is empty.
    [ -z "$current_value" ] || return 0

    secret_file="$(printenv "$file_variable_name" 2>/dev/null || true)"

    [ -n "$secret_file" ] || return 0

    if [ ! -r "$secret_file" ]; then
        echo "Secret file configured by $file_variable_name is not readable." >&2
        exit 78
    fi

    secret_value="$(cat "$secret_file")"
    if [ -z "$secret_value" ]; then
        echo "Secret file configured by $file_variable_name is empty." >&2
        exit 78
    fi

    export "$variable_name=$secret_value"
    unset current_value secret_value
}

# Docker/Compose secrets are loaded before Laravel bootstraps so every command
# (database readiness, migrations, workers, and FPM) observes the same values.
load_secret APP_KEY APP_KEY_FILE
load_secret DB_PASSWORD DB_PASSWORD_FILE
load_secret REDIS_PASSWORD REDIS_PASSWORD_FILE

for directory in \
    bootstrap/cache \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs
do
    mkdir -p "$directory"
    if [ ! -w "$directory" ]; then
        echo "Laravel runtime directory is not writable: $directory" >&2
        echo "Fix the mounted volume ownership before restarting this container." >&2
        exit 73
    fi
done

if is_true "${WAIT_FOR_DATABASE:-true}"; then
    wait_timeout="${DB_WAIT_TIMEOUT_SECONDS:-60}"
    wait_interval="${DB_WAIT_INTERVAL_SECONDS:-2}"

    case "$wait_timeout:$wait_interval" in
        *[!0-9:]*)
            echo "DB_WAIT_TIMEOUT_SECONDS and DB_WAIT_INTERVAL_SECONDS must be whole seconds." >&2
            exit 64
            ;;
    esac

    if [ "$wait_timeout" -lt 1 ] || [ "$wait_interval" -lt 1 ]; then
        echo "Database wait timeout and interval must be greater than zero." >&2
        exit 64
    fi

    echo "Waiting for the configured database connection..."
    elapsed=0
    until php /usr/local/bin/farahna-database-ready; do
        if [ "$elapsed" -ge "$wait_timeout" ]; then
            echo "Database did not become ready within ${wait_timeout} seconds." >&2
            exit 1
        fi

        sleep "$wait_interval"
        elapsed=$((elapsed + wait_interval))
    done
    echo "Database connection is ready."
fi

if is_true "${RUN_MIGRATIONS:-false}"; then
    php artisan migrate --force --isolated --no-interaction
fi

optimize="${OPTIMIZE_LARAVEL:-${RUN_OPTIMIZE:-}}"
if [ -z "$optimize" ]; then
    case "${APP_ENV:-production}" in
        production|staging) optimize=true ;;
        *) optimize=false ;;
    esac
fi

if is_true "$optimize"; then
    php artisan optimize --no-ansi
else
    php artisan optimize:clear --no-ansi
fi

exec "$@"
