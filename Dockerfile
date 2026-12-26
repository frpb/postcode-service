FROM dunglas/frankenphp:1-php8.4-alpine

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# HTTP only: TLS is up to the reverse proxy
ENV APP_ENV=prod SERVER_NAME=:80 COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

COPY html/composer.json html/composer.lock html/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

COPY html/ ./
COPY html/php.ini "$PHP_INI_DIR/conf.d/app.ini"
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer dump-env prod \
    && php bin/console cache:clear \
    && mkdir -p var/data

# The SQLite database and the generated admin password live here
VOLUME /app/var/data

COPY docker-entrypoint.sh /usr/local/bin/app-entrypoint.sh
ENTRYPOINT ["sh", "/usr/local/bin/app-entrypoint.sh"]
# Setting ENTRYPOINT resets the CMD of the base image
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
