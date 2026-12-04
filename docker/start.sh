#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-8000}"

if [ ! -f /var/www/html/.env ]; then
    cp /var/www/html/.env.example /var/www/html/.env
fi

# Support Render's DATABASE_URL seamlessly
if [ -n "${DATABASE_URL:-}" ] && [ -z "${DB_URL:-}" ]; then
    export DB_URL="${DATABASE_URL}"
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
fi

# Set APP_URL to Render's external HTTPS URL if available
if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    touch /var/www/html/database/database.sqlite
fi

if [ -z "${APP_KEY:-}" ]; then
    php artisan key:generate --force
fi

# Render internal Laravel API URL for Baileys sidecar in same container
export LARAVEL_API_URL="${LARAVEL_API_URL:-http://127.0.0.1:${PORT}}"

php artisan config:clear
php artisan migrate --force
php artisan db:seed --class=GoReparrStockSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Render nginx config with dynamic $PORT
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/sites-available/default

php-fpm -D
nginx -g 'daemon off;' &

# Laravel Auto-Ping loop (keeps Render Free Web Service awake)
php artisan app:auto-ping --loop &

# Run Baileys WhatsApp Bot in foreground
exec node /var/www/html/baileys-bot/index.js
