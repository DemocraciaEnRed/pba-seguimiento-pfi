#!/bin/sh
set -e

# vendor lives in a container volume; reinstall only when composer.lock changes.
lock_hash="$(sha256sum composer.lock | cut -d ' ' -f 1)"
if [ ! -f vendor/autoload.php ] || [ "$(cat vendor/.composer-lock.sha256 2>/dev/null)" != "$lock_hash" ]; then
    composer install --no-interaction --prefer-dist
    echo "$lock_hash" > vendor/.composer-lock.sha256
fi

exec "$@"
