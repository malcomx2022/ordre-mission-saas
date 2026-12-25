# Deux images : « app » (API, file d'attente, planificateur) et « web » (interface, HTTPS).
FROM php:8.4-fpm-trixie AS php
RUN apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl bcmath gd zip pcntl \
    && rm -rf /var/lib/apt/lists/*

FROM php AS dependances
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /srv/app
COPY backend/composer.json backend/composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY backend ./
RUN mkdir -p bootstrap/cache && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --no-scripts --classmap-authoritative \
    && php artisan package:discover --ansi

FROM php AS app
COPY deploiement/images/php.ini /usr/local/etc/php/conf.d/zz-ordre-mission.ini
COPY deploiement/images/fpm.conf /etc/ordre-mission/fpm.conf
COPY --chmod=755 deploiement/images/demarrer.sh /usr/local/bin/demarrer
COPY --from=dependances /srv/app /srv/app
WORKDIR /srv/app
RUN mkdir -p storage && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["demarrer"]
CMD ["php-fpm", "--fpm-config", "/etc/ordre-mission/fpm.conf"]

FROM node:22-bookworm-slim AS interface
WORKDIR /srv/interface
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend ./
RUN npm run build

FROM caddy:2 AS web
COPY deploiement/images/Caddyfile /etc/caddy/Caddyfile
COPY --from=interface /srv/interface/dist /srv/interface
COPY deploiement/images/runtime-config.js /srv/interface/runtime-config.js
