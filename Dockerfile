FROM php:8.2-fpm-alpine

RUN apk add --no-cache \
    nginx \
    supervisor \
    mysql-client \
    libzip-dev \
    zip \
    && docker-php-ext-install pdo_mysql zip opcache

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/php-fpm.d/zz-env.conf /usr/local/etc/php-fpm.d/zz-env.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

WORKDIR /var/www/html
COPY . .

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 8080
ENTRYPOINT ["/entrypoint.sh"]
