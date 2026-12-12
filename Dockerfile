FROM php:8-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends python3-pil libraqm0 fonts-noto-color-emoji \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo 'expose_php=Off' > "$PHP_INI_DIR/conf.d/event-hub.ini" \
    && a2disconf other-vhosts-access-log serve-cgi-bin

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY src/ /var/www/src/
COPY public/ /var/www/html/
