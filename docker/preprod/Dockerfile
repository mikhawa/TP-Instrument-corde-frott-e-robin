# syntax=docker/dockerfile:1
# Images de PRÉPRODUCTION (Dokploy) : cibles `php` (php-fpm) et `nginx` (statiques + proxy FastCGI).
# Contexte de build = racine du dépôt (voir docker/preprod/compose.yaml). Le Dockerfile de dev reste docker/php/Dockerfile.

# ---- Base PHP : extensions alignées sur docker/php/Dockerfile ----
FROM php:8.5-fpm AS base
COPY --from=ghcr.io/mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql gd imagick opcache zip \
    && rm -rf /var/lib/apt/lists/*
# php.ini de production officiel, puis surcharges de l'application
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/preprod/php.ini /usr/local/etc/php/conf.d/zz-app.ini

# ---- Build : dépendances de prod, assets compilés, cache chauffé ----
FROM base AS build
RUN apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.11 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1

# Couche des dépendances (mise en cache tant que composer.* ne change pas)
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p var public/uploads/products public/media

# Valeurs factices UNIQUEMENT pour le build (jamais conservées : les vraies valeurs viennent de l'environnement à l'exécution)
RUN export APP_SECRET=build-only DATABASE_URL='mysql://u:p@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4' \
        TRUSTED_HOSTS='^localhost$' TRUSTED_PROXIES= DEFAULT_URI=http://localhost MAILER_DSN=null://null \
    && php bin/console importmap:install \
    && php bin/console assets:install public \
    && php bin/console asset-map:compile \
    && php bin/console cache:warmup \
    && rm -rf var/log/*

# ---- Cible php : php-fpm non-root ----
FROM base AS php
WORKDIR /var/www/html
# Code en root:root (lecture seule pour php-fpm) ; www-data n'écrit que dans var/, public/uploads et public/media
COPY --from=build /app /var/www/html
COPY --chmod=0755 docker/preprod/entrypoint.sh /usr/local/bin/app-entrypoint
# Dossiers inscriptibles uniquement (le volume nommé hérite de ces droits à sa création)
RUN mkdir -p var/cache var/log public/uploads/products public/media \
    && chown -R www-data:www-data var public/uploads public/media \
    && chown root:root /var/www/html && chmod 755 /var/www/html
USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# ---- Cible nginx : embarque public/ (assets compilés), sans PHP ----
FROM nginx:1.28-alpine AS nginx
COPY docker/preprod/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/public /var/www/html/public
RUN mkdir -p /var/www/html/public/uploads /var/www/html/public/media
