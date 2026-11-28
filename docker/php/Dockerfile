FROM php:8.4-fpm-alpine

# Зручний інсталятор PHP-розширень (сам ставить і прибирає build-залежності)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apk add --no-cache git unzip bash \
    && install-php-extensions \
        intl \
        pdo_pgsql \
        zip \
        opcache \
        apcu \
        amqp \
        xdebug

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    XDEBUG_MODE=off

WORKDIR /var/www/app
