# Stage 1: Install production PHP dependencies with Composer
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

# Stage 2: Production PHP 8.4-FPM + Nginx runtime (Render + Supabase PostgreSQL/S3)
FROM php:8.4-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    gettext-base \
    libpq-dev \
    libzip-dev \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        pdo_mysql \
        gd \
        intl \
        zip \
        bcmath \
        exif \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# Custom PHP.ini (12M upload / 16M post / 256M memory / OPcache)
COPY docker/php.ini /usr/local/etc/php/conf.d/zoi-production.ini

# Nginx template rendered at container start with Render's dynamic $PORT
COPY docker/nginx.conf.template /etc/nginx/templates/default.conf.template

WORKDIR /var/www/html

# Copy application source and prebuilt Composer vendor directory
COPY . .
COPY --from=vendor /app/vendor ./vendor

# Run package discovery and prepare writable directories
RUN php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /var/www/html/docker/entrypoint.sh

EXPOSE 10000

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
