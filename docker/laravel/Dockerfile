# syntax=docker/dockerfile:1
# Build context is the repository root (see compose.yaml / compose.prod.yaml).
# Targets:
#   development - source is bind-mounted, deps installed by the entrypoint
#   production  - source, vendor and RoadRunner binary baked into the image

# ---------- base: PHP + extensions + composer ----------
FROM php:8.4-cli AS base

WORKDIR /var/www/html

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    curl \
    supervisor \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring bcmath gd zip pcntl sockets \
    && rm -rf /var/lib/apt/lists/*

COPY docker/laravel/uploads.ini /usr/local/etc/php/conf.d/99-uploads.ini

COPY --from=composer:2.9 /usr/bin/composer /usr/bin/composer

EXPOSE 8000

# ---------- development ----------
FROM base AS development

# Node is only needed in dev (Laravel's own vite/tailwind tooling).
COPY --from=node:24-bookworm /usr/local /usr/local

COPY docker/laravel/entrypoint.development.sh /usr/local/bin/
COPY docker/laravel/supervisord.development.conf /etc/supervisor/conf.d/
RUN chmod +x /usr/local/bin/entrypoint.development.sh

# Source, vendor and node_modules come from the bind mount at runtime;
# composer/npm install run in the entrypoint.
CMD ["bash", "/usr/local/bin/entrypoint.development.sh"]

# ---------- production ----------
FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Install dependencies first so this layer is cached when only app code changes.
COPY laravel-app/composer.json laravel-app/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY laravel-app/ ./

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && ./vendor/bin/rr get-binary -n --location /var/www/html \
    && touch .rr.yaml \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
       storage/logs storage/app/public storage/app/private bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache .rr.yaml

COPY docker/laravel/entrypoint.production.sh /usr/local/bin/
COPY docker/laravel/supervisord.production.conf /etc/supervisor/conf.d/
RUN chmod +x /usr/local/bin/entrypoint.production.sh

CMD ["bash", "/usr/local/bin/entrypoint.production.sh"]
