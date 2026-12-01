#!/bin/sh
# Entrypoint shared by the app, init, worker and scheduler containers.
set -e

# Wait for MySQL (the compose health check covers start-up; this covers restarts).
if [ "${WAIT_FOR_DATABASE:-1}" = "1" ]; then
    attempts=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 60 ]; then
            echo "Database still unreachable after 60 s, giving up." >&2
            exit 1
        fi
        sleep 1
    done
fi

exec "$@"
