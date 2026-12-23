FROM php:8.2-apache-bookworm AS php-runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

ENV PORT=10000 \
    SESSION_DRIVER=file
WORKDIR /var/www/html

COPY docker/apache-ports.conf /etc/apache2/ports.conf
COPY docker/apache-site.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/helpdesk.ini

FROM php-runtime AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && php artisan package:discover --no-interaction

FROM php-runtime
COPY --from=dependencies /var/www/html /var/www/html
COPY --chmod=755 docker/start-staging.sh /usr/local/bin/start-helpdesk-staging
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage \
    && apache2ctl configtest

EXPOSE 10000
CMD ["apache2-foreground"]
