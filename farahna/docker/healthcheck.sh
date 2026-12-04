#!/bin/sh
set -eu

has_fpm=false

for command_file in /proc/[0-9]*/cmdline; do
    [ -r "$command_file" ] || continue
    command_line="$(tr '\000' ' ' < "$command_file" 2>/dev/null || true)"

    case "$command_line" in
        *php-fpm*)
            has_fpm=true
            break
            ;;
        *"artisan queue:work"*|*"artisan queue:listen"*|*"artisan horizon"*|*"artisan schedule:work"*)
            # Docker already treats a missing main process as a stopped
            # container. Finding the expected long-running Artisan process is
            # therefore the useful liveness signal for worker-only containers.
            exit 0
            ;;
    esac
done

if [ "$has_fpm" = true ]; then
    response="$({ \
        SCRIPT_NAME=/fpm-ping \
        SCRIPT_FILENAME=/fpm-ping \
        REQUEST_METHOD=GET \
        REQUEST_URI=/fpm-ping \
        cgi-fcgi -bind -connect 127.0.0.1:9000; \
    } 2>/dev/null)" || exit 1

    printf '%s' "$response" | grep -q 'pong'
    exit $?
fi

echo "No supported Farahna runtime process was found." >&2
exit 1
