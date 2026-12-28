# syntax=docker/dockerfile:1
FROM php:8.5-fpm-bookworm AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends \
    libicu-dev libpq-dev libzip-dev libpng-dev libfreetype6-dev libwebp-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-webp \
    && docker-php-ext-install -j4 intl pdo_pgsql bcmath pcntl zip gd \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/html

FROM runtime AS development
CMD ["php-fpm"]
