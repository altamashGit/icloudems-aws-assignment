# Stage 1: Composer dependencies
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
RUN composer install --no-dev --no-interaction --prefer-dist

# Stage 2: PHP-FPM + Nginx
FROM php:8.3-fpm-alpine

RUN apk add --no-cache nginx \
    && docker-php-ext-install pdo_mysql \
    && mkdir -p /tmp/nginx/client-body /tmp/nginx/proxy /tmp/nginx/fastcgi /tmp/nginx/uwsgi /tmp/nginx/scgi \
    && chown -R www-data:www-data /tmp/nginx

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY docker/nginx.conf /etc/nginx/nginx.conf

RUN chmod -R a+rX /var/www/html && chmod 644 /etc/nginx/nginx.conf

ENV APP_ENV=production
USER www-data
EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=3s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/health || exit 1

CMD sh -c "php-fpm -D && exec nginx -c /etc/nginx/nginx.conf -g 'daemon off;'"
