# syntax=docker/dockerfile:1

FROM php:8.5-cli-trixie AS build

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libicu-dev libzip-dev ca-certificates curl gnupg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip bcmath pcntl \
    && curl -fsSL https://deb.nodesource.com/setup_22.x -o /tmp/nodesource.sh \
    && bash /tmp/nodesource.sh \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -f /tmp/nodesource.sh \
    && rm -rf /var/lib/apt/lists/*

# Pin the Composer 2 source image to its verified minor release.
COPY --from=composer:2.10 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/root/.cache/composer

COPY composer.json composer.lock ./

# Production images leave out require-dev. docker-compose.override.yml (local
# only) sets this to true so the local stack has Faker for the demo seeders.
ARG COMPOSER_DEV=false

# --ignore-platform-req=ext-gd: GD is installed in the app stage, where the
# quotation letters use it (setasign/fpdf requires it too). This stage only
# installs packages and builds assets, so Composer is told not to look for it
# here, in the install and in the autoloader's platform check.
#
# Packages download from GitHub, which now and then answers 502/503/504 for a
# minute. Composer 2.10 no longer falls back to a git clone (source-fallback
# is off for security and goes away in 2.11), so one bad response fails the
# build. Try up to three times, waiting longer each time: the cache mount
# keeps what already arrived, so a retry fetches only what failed. A real
# error (a bad lock file) fails all three and stops the build as before.
RUN --mount=type=cache,target=/root/.cache/composer \
    for attempt in 1 2 3; do \
        composer install $([ "$COMPOSER_DEV" = true ] || echo --no-dev) --ignore-platform-req=ext-gd \
            --no-scripts --no-autoloader --prefer-dist --no-interaction \
        && exit 0; \
        [ "$attempt" = 3 ] && exit 1; \
        echo "composer install failed (attempt $attempt of 3); retrying in $((attempt * 20))s" >&2; \
        sleep $((attempt * 20)); \
    done

# Host storage may contain private backups, uploads, keys, or test artifacts.
COPY --exclude=storage --exclude=bootstrap/cache . .

# Never carry host configuration caches or development-provider manifests forward.
RUN rm -f bootstrap/cache/*.php \
    && mkdir -p storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs storage/app/public storage/app/private bootstrap/cache \
    && composer dump-autoload --optimize $([ "$COMPOSER_DEV" = true ] || echo --no-dev) --ignore-platform-req=ext-gd --no-interaction

# Besides COMPOSER_DEV, the public asset URL and Mapbox's public (pk.) token
# are the only build arguments: both end up in the browser anyway. Secrets
# belong at runtime.
ARG VITE_ASSET_URL
ENV VITE_ASSET_URL=$VITE_ASSET_URL
ARG VITE_MAPBOX_PUBLIC_TOKEN
ENV VITE_MAPBOX_PUBLIC_TOKEN=$VITE_MAPBOX_PUBLIC_TOKEN

RUN --mount=type=cache,target=/root/.npm \
    cp .env.example .env \
    && php artisan key:generate --force --no-interaction \
    && php artisan wayfinder:generate --no-interaction \
    && npm ci \
    && npm run build \
    && rm -rf node_modules \
    && rm -f .env

FROM php:8.5-fpm-trixie AS app

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev libicu-dev libzip-dev libpq5 libicu76 libzip5 \
        postgresql-client-17 libfcgi-bin \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip bcmath pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear \
    && php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);' \
    && apt-get purge -y --auto-remove libpq-dev libicu-dev libzip-dev $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# GD: the quotation letters turn each stone's portrait photo to landscape
# (app/Services/QuotationLetter/StonePhoto.php), and the tests'
# UploadedFile::fake()->image() draws with it too.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS libpng-dev libjpeg62-turbo-dev libfreetype-dev libwebp-dev \
        libpng16-16t64 libjpeg62-turbo libfreetype6 libwebp7 \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS libpng-dev libjpeg62-turbo-dev libfreetype-dev libwebp-dev \
    && rm -rf /var/lib/apt/lists/* \
    && php -r 'exit(extension_loaded("gd") ? 0 : 1);'

# PHP 8.5 compiles OPcache into PHP; it must not be installed as a shared extension.
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# Replace, rather than extend, the default pool so it has no user/group directives.
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf

COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html

RUN mkdir -p storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs storage/app/public storage/app/private bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u+rwX,g+rwX storage bootstrap/cache

COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/app-entrypoint

USER www-data
EXPOSE 9000

HEALTHCHECK --interval=30s --timeout=5s --retries=3 --start-period=20s \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q '^pong'

ENTRYPOINT ["/usr/local/bin/app-entrypoint"]
CMD ["php-fpm"]

FROM caddy:2.11-alpine AS web

COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY --from=app /var/www/html/public /var/www/html/public

HEALTHCHECK --interval=30s --timeout=5s --retries=3 --start-period=20s \
    CMD wget -q -O /dev/null http://127.0.0.1:2019/config/ || exit 1
