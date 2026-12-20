FROM composer:2 AS composer

FROM php:8.5-apache AS development
# Client MariaDB : `cron.php backup` lance mysqldump, comme chez Hostinger.
# pdo_pgsql : `bin/import-export.php` lit la base Neon de la version Vercel.
# GD avec JPEG, PNG et WebP : les photos envoyées depuis l'administration sont
# redimensionnées et converties en WebP, comme le fait PHP chez Hostinger.
RUN apt-get update && apt-get install -y --no-install-recommends git unzip mariadb-client libjpeg62-turbo-dev libpng-dev libwebp-dev libpq-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql pdo_pgsql gd exif \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/apache.conf /etc/apache2/conf-enabled/arbeaute.conf
# Le dossier des fichiers envoyés, inscriptible par Apache comme chez Hostinger.
RUN install -d -o www-data -g www-data /var/www/html/media/uploads
WORKDIR /var/www/html/api

# Reproduit public_html : pages prérendues à la racine, API dans /api.
FROM development AS production
COPY api /var/www/html/api
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && install -d -o www-data -g www-data /var/www/html/api/storage
COPY build/client /var/www/html
