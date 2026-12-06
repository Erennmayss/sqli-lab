FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && docker-php-ext-install pdo_mysql \
    && a2enmod headers rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/sqli-lab.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

COPY src/ /var/www/html/src/
COPY database/ /var/www/html/database/
COPY public/ /var/www/html/public/
COPY activites/ /var/www/html/public/activites/
COPY tests/ /var/www/html/tests/

RUN mkdir -p /var/www/html/logs \
    && chown -R www-data:www-data /var/www/html/logs \
    && chmod 750 /var/www/html/logs

EXPOSE 80
