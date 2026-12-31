FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM node:22-alpine AS pages
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY tsconfig.json vite.config.ts ./
COPY resources resources
RUN npm run build

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_mysql pdo_pgsql gd zip intl pcntl opcache \
    && apt-get update && apt-get install -y --no-install-recommends poppler-utils ffmpeg && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY docker/php.ini $PHP_INI_DIR/conf.d/almirah.ini
COPY --from=vendor /app .
COPY --from=pages /app/public/build public/build
RUN mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr SERVER_NAME=:8000
USER www-data
VOLUME /app/storage/app
EXPOSE 8000
HEALTHCHECK CMD curl -fs http://localhost:8000/up || exit 1
ENTRYPOINT ["sh", "/app/docker/start.sh"]
CMD ["web"]
