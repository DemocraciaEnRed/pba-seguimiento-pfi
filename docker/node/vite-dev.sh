#!/bin/sh
set -e

# node_modules lives in a container volume; reinstall only when package-lock.json changes.
lock_hash="$(sha256sum package-lock.json | cut -d ' ' -f 1)"
if [ "$(cat node_modules/.package-lock.sha256 2>/dev/null)" != "$lock_hash" ]; then
    npm ci --no-audit --no-fund
    echo "$lock_hash" > node_modules/.package-lock.sha256
fi

exec node_modules/.bin/vite "$@"
