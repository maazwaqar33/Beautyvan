FROM composer:2.10.0@sha256:1b73755de4f19775ba6087fd5313664493e06fab72b6fc27dc2044e87bb7c4c3 AS composer
FROM php:8.6.1-fpm-bookworm@sha256:fe7829b20fac2aa8cf4465eb1f8405f786ed6d597fba7e53040c0c74de3225fd AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libonig-dev unzip \
    && docker-php-ext-install mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN printf '%s\n' 'display_errors=Off' 'log_errors=On' 'date.timezone=UTC' > /usr/local/etc/php/conf.d/beautyvan.ini \
    && printf '%s\n' '[www]' 'clear_env = no' > /usr/local/etc/php-fpm.d/zz-beautyvan.conf

FROM runtime AS application
COPY backend/composer.json backend/composer.lock ./
COPY backend/ ./
RUN --mount=type=cache,target=/root/.cache/composer \
    composer install --no-interaction --prefer-dist --no-progress
