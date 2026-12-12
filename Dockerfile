FROM php:8-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libzip-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install -j4 pdo_mysql gd zip \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo 'expose_php=Off' > "$PHP_INI_DIR/conf.d/event-hub.ini"

COPY assets/ /var/www/assets/
COPY database/ /var/www/database/
COPY install.php cleanup.php /var/www/
COPY src/ /var/www/src/
COPY public/ /var/www/html/
