# Stage 0: build the React app (frontend/) into public/spa, which Laravel serves (see routes/web.php).
# public/spa is git-ignored, so it must be built here.
FROM node:22-bookworm-slim AS assets
WORKDIR /app/frontend
COPY frontend/package.json frontend/package-lock.json ./
# Same policy as the root .npmrc: no install scripts from dependencies.
RUN npm ci --ignore-scripts
COPY frontend/ ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions intl zip pdo_pgsql \
    && printf '%s\n' \
        'upload_max_filesize=3M' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        'opcache.memory_consumption=128' \
        'opcache.interned_strings_buffer=16' \
        'opcache.max_accelerated_files=20000' \
        'realpath_cache_size=4096K' \
        'realpath_cache_ttl=600' \
        > "$PHP_INI_DIR/conf.d/99-production.ini"
WORKDIR /app

FROM base AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --optimize-autoloader --prefer-dist
COPY . .
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && php artisan route:cache \
    && php artisan event:cache \
    && php artisan view:cache

FROM base AS runtime
COPY --from=dependencies --chown=www-data:www-data /app /app
COPY --from=assets --chown=www-data:www-data /app/public/spa /app/public/spa
COPY --chown=www-data:www-data Caddyfile /etc/frankenphp/Caddyfile
RUN setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && chown -R www-data:www-data /config/caddy /data/caddy
ENV PORT=80 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    CACHE_STORE=file \
    SESSION_DRIVER=cookie \
    DB_CONNECT_TIMEOUT=5 \
    BCRYPT_ROUNDS=10 \
    QUEUE_CONNECTION=sync \
    TRUSTED_PROXIES=*
USER www-data
CMD ["sh", "-c", "php artisan config:cache || true; exec frankenphp run --config /etc/frankenphp/Caddyfile"]
