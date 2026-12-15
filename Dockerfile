# One image, six roles.
#
# Every service in this platform is the same code with a different ROLE, and
# the role chooses one of twelve entry points: an HTTP server or a control
# loop, for each of six services. ADR 2 argues the trade: one image means one
# build and one digest to promote, and it means a change to loyalty produces a
# new digest for all six. Independent *deployment* survives -- Cloud Run gets
# six services and we deploy the ones whose code changed -- independent
# *build* does not, and for fourteen people that has been the cheaper side.
FROM php:8.3-cli-alpine AS build

# pdo_pgsql is the only extension this platform adds. There is no framework
# and no runtime dependency in vendor/: composer is here for the autoloader
# and for PHPUnit, which does not ship.
RUN apk add --no-cache --virtual .build postgresql-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql \
 && apk del .build \
 && apk add --no-cache libpq

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts

FROM php:8.3-cli-alpine AS runtime

RUN apk add --no-cache --virtual .build postgresql-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql \
 && apk del .build \
 && apk add --no-cache libpq curl \
 && adduser -D -u 10001 shop

# Production settings, not the defaults. opcache is on because every request
# re-reads the same few files; display_errors is off because an error belongs
# in the log, not in a response.
RUN docker-php-ext-install -j"$(nproc)" opcache \
 && printf '%s\n' \
    'opcache.enable=1' \
    'opcache.enable_cli=1' \
    'opcache.validate_timestamps=0' \
    'display_errors=0' \
    'log_errors=1' \
    'error_log=/dev/stdout' \
    'memory_limit=192M' \
    > /usr/local/etc/php/conf.d/maltashop.ini

WORKDIR /app
COPY --from=build /app/vendor ./vendor
COPY lib ./lib
COPY services ./services
COPY bin ./bin

USER shop
ENV ROLE=order PORT=8080
EXPOSE 8080
ENTRYPOINT ["sh", "/app/bin/entrypoint.sh"]
