#!/usr/bin/env bash
set -e

# Render dynamically injects $PORT (defaults to 10000)
PORT="${PORT:-10000}"
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure writable Laravel storage directories
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Ensure public storage symlink exists
if [ ! -L public/storage ]; then
    php artisan storage:link || true
fi

# Cache configuration, routes, and Blade views for fast production performance
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Run database migrations safely against Neon PostgreSQL
php artisan migrate --force

# Seed required baseline settings/roles idempotently
php artisan db:seed --class=ProductionSeeder --force

# Optionally bootstrap initial admin user from Render environment variables
if [ -n "${ADMIN_EMAIL:-}" ] && [ -n "${ADMIN_PASSWORD:-}" ]; then
    php artisan zoi:create-admin \
        --name="${ADMIN_NAME:-Zoi Owner}" \
        --email="${ADMIN_EMAIL}" \
        --password="${ADMIN_PASSWORD}" \
        --no-interaction || true
fi

exec apache2-foreground
