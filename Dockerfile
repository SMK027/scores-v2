# syntax=docker/dockerfile:1
# =============================================================================
# Image de l'application Scores (PHP 8.4 + Apache), en plusieurs étapes.
#
#   target dev  : docker-compose.dev.yml — code monté depuis l'hôte, php.ini de développement,
#                 OPcache revalide les fichiers modifiés.
#   target prod : docker-compose.yml (VPS) — code, dépendances Composer sans paquets de dev et
#                 assets Vite compilés dans l'image ; php.ini de production, OPcache sans
#                 revalidation (un déploiement = une nouvelle image).
# =============================================================================

# --- Assets front (Vite) ------------------------------------------------------
FROM node:24-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- Dépendances PHP de production ---------------------------------------------
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
# leofranz/supervision-client vient d'un dépôt Git privé (SSH, port 2222) : la clé reste sur l'hôte,
# transmise par l'agent SSH de BuildKit (docker compose build --ssh default), jamais copiée dans l'image.
RUN mkdir -p ~/.ssh && ssh-keyscan -p 2222 git.leofranz.fr >> ~/.ssh/known_hosts
# Les scripts (package:discover) ont besoin de l'application : lancés plus bas, après la copie du code.
RUN --mount=type=ssh composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader \
        --ignore-platform-req=ext-gd --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-bcmath

# --- Base commune ---------------------------------------------------------------
FROM php:8.4-apache AS base

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    git \
    curl \
    cron \
    mariadb-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd pdo pdo_mysql zip opcache bcmath pcntl \
    && a2enmod rewrite remoteip \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Configure mod_remoteip to trust Docker network and read real client IP
RUN echo '<IfModule remoteip_module>\n\
    RemoteIPHeader X-Forwarded-For\n\
    RemoteIPInternalProxy 172.16.0.0/12\n\
    RemoteIPInternalProxy 10.0.0.0/8\n\
    RemoteIPInternalProxy 192.168.0.0/16\n\
    RemoteIPInternalProxy 127.0.0.1\n\
</IfModule>' > /etc/apache2/conf-available/remoteip.conf \
    && a2enconf remoteip

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set document root to public/
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Uploads : moteur PHP désactivé et scripts refusés (défense en profondeur)
RUN printf '<Directory /var/www/html/public/uploads>\n    php_admin_flag engine off\n    Options -ExecCGI -Indexes\n    AllowOverride None\n    <FilesMatch "\\.(php[0-9]?|phtml|phar|pht|phps)$">\n        Require all denied\n    </FilesMatch>\n</Directory>\n' > /etc/apache2/conf-available/uploads-noexec.conf \
    && a2enconf uploads-noexec

# Réglages PHP communs
RUN echo "upload_max_filesize = 10M" >> "$PHP_INI_DIR/conf.d/custom.ini" \
    && echo "post_max_size = 12M" >> "$PHP_INI_DIR/conf.d/custom.ini" \
    && echo "memory_limit = 256M" >> "$PHP_INI_DIR/conf.d/custom.ini"

WORKDIR /var/www/html

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh
ENTRYPOINT ["docker-entrypoint.sh"]

EXPOSE 80

# --- Développement : le code est monté par docker-compose.dev.yml ----------------
FROM base AS dev
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# --- Production -------------------------------------------------------------------
FROM base AS prod
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo "opcache.enable=1"; \
        echo "opcache.enable_cli=0"; \
        echo "opcache.memory_consumption=192"; \
        echo "opcache.interned_strings_buffer=16"; \
        echo "opcache.max_accelerated_files=20000"; \
        echo "opcache.validate_timestamps=0"; \
        echo "expose_php=Off"; \
    } > "$PHP_INI_DIR/conf.d/opcache-prod.ini" \
    && echo "ServerTokens Prod\nServerSignature Off" > /etc/apache2/conf-available/zz-hardening.conf \
    && a2enconf zz-hardening

COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build

# Autoloader optimisé (classmap) et découverte des paquets ; une erreur ici fait échouer la construction.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && mkdir -p public/uploads storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads \
    && chmod -R 775 storage bootstrap/cache
