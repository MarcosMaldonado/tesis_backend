FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --optimize-autoloader

FROM php:8.3-fpm-alpine
RUN apk add --no-cache icu-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev oniguruma-dev sqlite-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql pdo_sqlite bcmath intl zip gd pcntl opcache \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps
WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY docker/uploads.ini /usr/local/etc/php/conf.d/zzz-uploads.ini
RUN chown -R www-data:www-data storage bootstrap/cache
COPY docker/entrypoint.sh /usr/local/bin/incidenclic-entrypoint
RUN chmod +x /usr/local/bin/incidenclic-entrypoint
ENTRYPOINT ["incidenclic-entrypoint"]
CMD ["php-fpm"]
