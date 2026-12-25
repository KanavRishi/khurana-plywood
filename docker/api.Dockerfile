# PHP API, queue worker and scheduler share this image.
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY backend .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM php:8.3-fpm-alpine
RUN apk add --no-cache icu-dev libpq-dev libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev postgresql16-client $PHPIZE_DEPS \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd opcache pcntl \
 && pecl install redis && docker-php-ext-enable redis && apk del $PHPIZE_DEPS
COPY docker/php.ini /usr/local/etc/php/conf.d/shop.ini
WORKDIR /var/www/backend
COPY --from=vendor --chown=www-data:www-data /app .
RUN rm -f bootstrap/cache/*.php && mkdir -p storage/framework/views storage/framework/cache storage/framework/sessions storage/logs storage/app/public storage/app/private \
 && chown -R www-data:www-data storage bootstrap/cache && ln -sfn ../storage/app/public public/storage
USER www-data
CMD ["php-fpm"]
