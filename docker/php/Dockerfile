FROM php:8.4-fpm-alpine

# Зручний інсталятор PHP-розширень (сам ставить і прибирає build-залежності)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apk add --no-cache git unzip bash bash-completion curl \
    && install-php-extensions \
        intl \
        pdo_pgsql \
        zip \
        opcache \
        apcu \
        amqp \
        xdebug

# Symfony CLI (symfony console, symfony check:security, ...)
ARG TARGETARCH
RUN curl -fsSL "https://github.com/symfony-cli/symfony-cli/releases/latest/download/symfony-cli_linux_${TARGETARCH}.tar.gz" \
        | tar -xz -C /usr/local/bin symfony \
    && symfony version --no-ansi

# Зручна оболонка: alias-и + автодоповнення по Tab
COPY bashrc /root/.bashrc

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    XDEBUG_MODE=off

WORKDIR /var/www/app
