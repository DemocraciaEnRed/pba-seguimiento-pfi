# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22
ARG NGINX_VERSION=1.27

FROM php:${PHP_VERSION}-fpm-alpine AS php-base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions bcmath exif gd intl opcache pcntl pdo_mysql redis zip

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /var/www/html

# Composer dependencies are resolved against the same PHP extensions used at runtime.
FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

FROM node:${NODE_VERSION}-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js jsconfig.json ./
COPY resources ./resources
COPY public ./public
RUN npm run build

FROM php-base AS app

COPY docker/php/opcache-production.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint

COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN --mount=type=bind,from=composer:2,source=/usr/bin/composer,target=/usr/bin/composer \
    composer dump-autoload --no-dev --optimize --no-interaction \
    && mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

FROM nginx:${NGINX_VERSION}-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=assets /app/public/build /var/www/html/public/build

RUN mkdir -p /var/www/storage-public

FROM php-base AS dev

ARG UID=1000
ARG GID=1000

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/dev-entrypoint.sh /usr/local/bin/dev-entrypoint

# Match the host user so files written through the bind mount keep the developer's ownership.
RUN apk add --no-cache shadow \
    && groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g www-data www-data \
    && mkdir -p \
        /var/www/html/vendor \
        /var/www/html/bootstrap/cache \
        /var/www/html/storage/app/public \
        /tmp/composer \
    && chown -R www-data:www-data /var/www/html /tmp/composer

ENV COMPOSER_HOME=/tmp/composer

USER www-data

ENTRYPOINT ["dev-entrypoint"]
CMD ["php-fpm"]

FROM node:${NODE_VERSION}-alpine AS vite-dev

ARG UID=1000
ARG GID=1000

RUN apk add --no-cache shadow \
    && groupmod -o -g "${GID}" node \
    && usermod -o -u "${UID}" -g node node \
    && mkdir -p /var/www/html/node_modules \
    && chown -R node:node /var/www/html

WORKDIR /var/www/html

USER node

ENTRYPOINT ["docker/node/vite-dev.sh"]
