# syntax=docker/dockerfile:1
# Build assets using the committed npm lockfile. Vite 8 requires Node >=22.12.
FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
RUN npm run build

FROM frontend AS frontend-test
RUN node --test tests/js/*.test.js

# Shared PHP-FPM runtime for web, worker, migration and PHP tests.
FROM php:8.4-fpm-bookworm AS php-base
WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip ffmpeg libpq-dev libzip-dev libsqlite3-dev \
        libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libicu-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd pdo_pgsql pcntl zip opcache intl bcmath \
    && if ! php -m | grep -qi '^pdo_sqlite$'; then docker-php-ext-install pdo_sqlite; fi \
    && php -r 'foreach (["gd","pdo_pgsql","pdo_sqlite","pcntl","posix","mbstring"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }' \
    && printf '%s\n' 'expose_php=Off' 'upload_max_filesize=26M' 'post_max_size=30M' 'memory_limit=256M' > "$PHP_INI_DIR/conf.d/tuntas.ini" \
    && printf '%s\n' '[www]' 'clear_env = no' 'catch_workers_output = yes' > /usr/local/etc/php-fpm.d/zz-tuntas.conf \
    && rm -rf /var/lib/apt/lists/*

FROM php-base AS composer-base
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./

FROM composer-base AS vendor-prod
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev

# Dev dependencies, SQLite, compiled assets and fixtures are available for CI.
FROM composer-base AS test
RUN composer install --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
COPY --from=frontend /app/public/build/ ./public/build/
RUN composer dump-autoload --optimize --no-interaction \
    && composer check-platform-reqs \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html
USER www-data
CMD ["php", "artisan", "test"]

# Application target: without development dependencies or Node.
FROM php-base AS runtime
LABEL org.opencontainers.image.source="https://github.com/Hackathon-Bismillah-Seporsi-Kemenangan/tuntas-laporan"
COPY --from=vendor-prod --chown=root:root /var/www/html/ /var/www/html/
COPY --from=frontend --chown=root:root /app/public/build/ /var/www/html/public/build/
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache
EXPOSE 9000
CMD ["php-fpm"]

# Nginx serves the exact assets from the same commit as PHP-FPM.
FROM nginx:stable-alpine AS web-runtime
LABEL org.opencontainers.image.source="https://github.com/Hackathon-Bismillah-Seporsi-Kemenangan/tuntas-laporan"
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=runtime /var/www/html/public/ /var/www/html/public/
EXPOSE 80
