#!/bin/sh
set -e

# Configuration comes from runtime environment variables, so the caches are built when the container starts.
if [ "${LARAVEL_OPTIMIZE_ON_START:-true}" = "true" ]; then
    php artisan optimize
fi

exec "$@"
