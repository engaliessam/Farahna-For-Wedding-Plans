# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-fpm-alpine AS php-runtime

RUN set -eux; \
    apk add --no-cache \
        ca-certificates \
        curl \
        fcgi \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libpq \
        libwebp \
        libzip \
        oniguruma \
        tini \
        tzdata; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        oniguruma-dev \
        postgresql-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        zip; \
    pecl install redis; \
    docker-php-ext-enable redis; \
    apk del .build-deps; \
    rm -rf /tmp/pear /var/cache/apk/*; \
    php -r 'foreach (["bcmath", "curl", "exif", "fileinfo", "gd", "intl", "mbstring", "Zend OPcache", "pcntl", "pdo_mysql", "pdo_pgsql", "redis", "zip"] as $extension) { if (! extension_loaded($extension)) { fwrite(STDERR, "Missing PHP extension: {$extension}\n"); exit(1); } }'

FROM php-runtime AS composer-build

COPY --from=composer:2.8 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer/cache \
    composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --prefer-dist

COPY . .
RUN mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
    && composer dump-autoload \
        --no-dev \
        --classmap-authoritative \
        --no-interaction \
    && composer check-platform-reqs --no-dev

FROM php-runtime AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

WORKDIR /var/www/html

COPY --from=composer-build --chown=root:root /app /var/www/html
COPY docker/php.ini /usr/local/etc/php/conf.d/99-farahna.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-farahna.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/farahna-entrypoint
COPY --chmod=0755 docker/healthcheck.sh /usr/local/bin/farahna-healthcheck
COPY --chmod=0755 docker/database-ready.php /usr/local/bin/farahna-database-ready

RUN set -eux; \
    mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs; \
    chown -R www-data:www-data storage bootstrap/cache; \
    find storage bootstrap/cache -type d -exec chmod 2775 {} +; \
    find storage bootstrap/cache -type f -exec chmod 0664 {} +

USER www-data

EXPOSE 9000
HEALTHCHECK --interval=10s --timeout=5s --start-period=20s --retries=6 CMD ["farahna-healthcheck"]
ENTRYPOINT ["/sbin/tini", "--", "farahna-entrypoint"]
CMD ["php-fpm", "-F"]

FROM nginx:1.27-alpine AS web

COPY docker/backend.nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=composer-build /app/public /var/www/html/public

EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=3s --start-period=10s --retries=5 CMD wget -qO- http://127.0.0.1:8080/up || exit 1
