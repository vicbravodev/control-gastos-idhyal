# Imagen de producción (Dokploy). La misma imagen sirve para las tres apps:
# gastos IDHYAL, gastos CONASIM y cuentas; cambia solo el .env de cada una.
# Desarrollo local sigue con Sail (compose.yaml).

FROM serversideup/php:8.5-fpm-nginx AS base
USER root
RUN install-php-extensions intl gd bcmath pcntl zip
USER www-data

# --- Compilar dependencias y front -------------------------------------------
FROM base AS build
USER root
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
WORKDIR /var/www/html
COPY --chown=www-data:www-data composer.json composer.lock ./
USER www-data
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY --chown=www-data:www-data package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-dev \
    && composer check-platform-reqs --no-dev \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules

# --- Imagen final -------------------------------------------------------------
FROM base
ENV PHP_OPCACHE_ENABLE=1
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
