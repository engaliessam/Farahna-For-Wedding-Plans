# syntax=docker/dockerfile:1.7

FROM composer:2.8 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/cache composer install \
    --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --optimize-autoloader
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi

FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache \
        icu-libs libpq libzip oniguruma curl \
    && apk add --no-cache --virtual .build-deps \
        icu-dev postgresql-dev libzip-dev oniguruma-dev $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" bcmath intl opcache pcntl pdo_pgsql zip \
    && apk del .build-deps
RUN apk add --no-cache --virtual .redis-build $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .redis-build
RUN apk add --no-cache su-exec

WORKDIR /var/www/html
COPY --from=composer --chown=www-data:www-data /app /var/www/html
COPY docker/php.ini /usr/local/etc/php/conf.d/99-farahna.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-farahna.conf
COPY docker/entrypoint.sh /usr/local/bin/farahna-entrypoint
RUN chmod +x /usr/local/bin/farahna-entrypoint \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
ENTRYPOINT ["farahna-entrypoint"]
CMD ["php-fpm", "-F"]

FROM nginx:1.27-alpine AS web
COPY docker/backend.nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=composer /app/public /var/www/html/public
EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=3s --retries=5 CMD wget -qO- http://127.0.0.1:8080/up || exit 1
