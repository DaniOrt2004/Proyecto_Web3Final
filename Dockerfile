FROM node:22-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader --no-scripts

FROM php:8.2-apache
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring zip opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . .
COPY --from=dependencies /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/legalconecta-entrypoint
RUN chmod +x /usr/local/bin/legalconecta-entrypoint \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr APP_LOCALE=es APP_FALLBACK_LOCALE=es
ENV FILESYSTEM_DISK=private PRIVATE_STORAGE_PATH=/var/data
ENV MYSQL_ATTR_SSL_CA=/var/www/html/storage/certificates/ca.pem
ENV APP_URL=https://legalconecta.onrender.com DB_CONNECTION=mysql
ENV DB_HOST=legalconecta-do675732-c1bf.e.aivencloud.com DB_PORT=17324 DB_DATABASE=legalconecta DB_USERNAME=avnadmin
ENV SESSION_DRIVER=database CACHE_STORE=file QUEUE_CONNECTION=sync
EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/legalconecta-entrypoint"]
CMD ["apache2-foreground"]
