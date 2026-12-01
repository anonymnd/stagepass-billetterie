#!/bin/sh
# One-shot init container: database schema, then demo data on the first start only.
set -e

echo "Applying database migrations..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

if [ "${LOAD_DEMO_DATA:-1}" = "1" ]; then
    users=$(php bin/console dbal:run-sql "SELECT COUNT(*) AS n FROM app_user" 2>/dev/null | grep -Eo '[0-9]+' | tail -1)
    if [ "${users:-0}" = "0" ]; then
        echo "Empty database: loading demo data (about one minute)..."
        # Fixtures are a dev tool: run them in the dev environment, against the same database.
        APP_ENV=dev APP_DEBUG=0 php bin/console doctrine:fixtures:load --no-interaction
    else
        echo "Demo data already present (${users} users): nothing to load."
    fi
fi

echo "StagePass is ready."
