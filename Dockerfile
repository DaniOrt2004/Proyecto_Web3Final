FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev ca-certificates openssl \
    && docker-php-ext-install pdo_mysql mbstring \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY public/ /var/www/html/public/
COPY shared/ /var/www/html/shared/
COPY admin/app/ /var/www/html/admin/app/
COPY admin/public/ /var/www/html/admin/public/

COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/php.ini /usr/local/etc/php/conf.d/legalconecta.ini

EXPOSE 80

CMD ["apache2-foreground"]