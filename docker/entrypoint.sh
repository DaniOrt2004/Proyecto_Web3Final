#!/bin/sh
set -eu

PORT="${PORT:-10000}"
sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf
printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf

PRIVATE_STORAGE_PATH="${PRIVATE_STORAGE_PATH:-/var/www/html/storage/app/private}"
mkdir -p "$PRIVATE_STORAGE_PATH" storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data "$PRIVATE_STORAGE_PATH" storage bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be set in the deployment environment." >&2
    exit 1
fi

php artisan config:clear
php artisan config:cache
exec "$@"
