#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-10000}"

# Render Nginx site config from template with dynamic $PORT
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/sites-available/default

# Ensure writable Laravel storage & cache directories
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Cache configuration and routes for production speed
php artisan config:cache
php artisan route:cache

# Run database migrations safely against Supabase PostgreSQL
php artisan migrate --force

# Seed baseline settings idempotently
php artisan db:seed --class=ProductionSeeder --force

# Optionally bootstrap initial owner account from Render environment variables
if [ -n "${ADMIN_EMAIL:-}" ] && [ -n "${ADMIN_PASSWORD:-}" ]; then
    php artisan zoi:create-admin \
        --name="${ADMIN_NAME:-Zoi Owner}" \
        --email="${ADMIN_EMAIL}" \
        --password="${ADMIN_PASSWORD}" \
        --no-interaction || true
fi

# Start PHP-FPM in background and run Nginx in foreground
php-fpm -D
exec nginx -g 'daemon off;'
