FROM php:8.2-cli

# Install system dependencies
RUN apt-get update -qq && \
    apt-get install -y -qq git unzip libzip-dev && \
    docker-php-ext-install mysqli pdo_mysql zip && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Configure PHP for development
COPY custom.ini /usr/local/etc/php/conf.d/custom.ini

WORKDIR /app