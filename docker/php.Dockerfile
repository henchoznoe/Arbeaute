FROM composer:2 AS composer

FROM php:8.5-apache AS development
RUN apt-get update && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/apache.conf /etc/apache2/conf-enabled/arbeaute.conf
WORKDIR /var/www/html/api

# Reproduit public_html : pages prérendues à la racine, API dans /api.
FROM development AS production
COPY api /var/www/html/api
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && install -d -o www-data -g www-data /var/www/html/api/storage
COPY build/client /var/www/html
