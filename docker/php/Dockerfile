FROM php:8.4-fpm-alpine

# Install system dependencies and build engines
RUN apk add --no-cache \
    bash \
    git \
    icu-dev \
    libzip-dev \
    linux-headers \
    $PHPIZE_DEPS

# Install production PHP extensions
RUN docker-php-ext-install -j$(nproc) \
    intl \
    opcache \
    pdo_mysql \
    zip

# Build and enable the native Redis extension for high-performance locking
RUN pecl install redis && docker-php-ext-enable redis

# Install Composer globally
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Adjust file permissions for Symfony's cache/logs engines
RUN chown -R www-data:www-data /var/www/html

USER www-data
