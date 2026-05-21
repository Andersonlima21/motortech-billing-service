FROM php:8.2-fpm-alpine AS base

RUN apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS openssl-dev curl-dev oniguruma-dev libxml2-dev autoconf g++ make \
    && apk add --no-cache git unzip libzip-dev icu-dev \
    && docker-php-ext-install -j$(nproc) bcmath mbstring opcache pcntl sockets zip intl \
    && pecl install mongodb && docker-php-ext-enable mongodb \
    && apk del .build-deps

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/billing

COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction --no-progress || true

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
    && chown -R www-data:www-data /var/www/billing/storage /var/www/billing/bootstrap

EXPOSE 9000

CMD ["php-fpm"]
