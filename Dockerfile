# syntax=docker/dockerfile:1
#
# StagePass images (level 5). One Dockerfile, two targets:
#   - app : PHP-FPM with the Symfony application (also used by the init, worker and scheduler services)
#   - web : nginx serving public/ and forwarding PHP requests to the app

########################################################################
# PHP application
########################################################################
FROM php:8.3-fpm-alpine AS app

# PHP extensions: pdo_mysql (Doctrine), intl (dates and currencies in French), zip (Composer), opcache.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip opcache \
    && apk add --no-cache tzdata fcgi

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-stagepass.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-stagepass.conf

WORKDIR /app
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    TZ=Africa/Casablanca

# Dependencies first, for layer caching. Dev packages are kept on purpose: the demo data (fixtures)
# is loaded by the init service. No scripts yet: the application code is not copied.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

COPY . .

RUN composer dump-autoload --optimize --classmap-authoritative \
    && php bin/console assets:install public --no-interaction \
    && php bin/console importmap:install --no-interaction \
    && php bin/console asset-map:compile --no-interaction \
    && php bin/console cache:warmup \
    && chown -R www-data:www-data var

COPY docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY docker/php/init.sh /usr/local/bin/stagepass-init
COPY docker/php/scheduler.sh /usr/local/bin/stagepass-scheduler
RUN chmod +x /usr/local/bin/docker-entrypoint /usr/local/bin/stagepass-init /usr/local/bin/stagepass-scheduler

HEALTHCHECK --interval=10s --timeout=3s --retries=5 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1

ENTRYPOINT ["docker-entrypoint"]
CMD ["php-fpm"]

########################################################################
# nginx front
########################################################################
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
# Static files only (compiled assets, EasyAdmin bundle assets); PHP stays in the app container.
COPY --from=app /app/public /app/public
