FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --ignore-platform-req=ext-bcmath \
    --prefer-dist \
    --no-scripts

FROM php:8.4-fpm AS production

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    zip \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd \
       --with-freetype \
       --with-jpeg \
    && docker-php-ext-install \
       pdo_mysql \
       bcmath \
       exif \
       gd \
       zip


COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN pecl install redis \
    && docker-php-ext-enable redis

COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www

# The repository is bind-mounted from the host and can have a different UID.
RUN git config --system --add safe.directory /var/www

COPY . .

COPY --from=vendor /app/vendor ./vendor

RUN mkdir -p storage bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

CMD ["php-fpm"]
