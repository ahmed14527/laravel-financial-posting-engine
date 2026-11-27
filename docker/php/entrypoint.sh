#!/usr/bin/env sh
set -e

cd /var/www/html/backend

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

if [ -f vendor/autoload.php ] && [ -f .env ]; then
    if ! grep -Eq '^APP_KEY=base64:.+' .env; then
        php artisan key:generate --force --ansi
    fi
fi

exec "$@"
