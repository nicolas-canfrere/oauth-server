# Pin FrankenPHP to an exact version: the floating `1-php8.5` tag resolves at build
# time, so two builds of the same commit can ship two different FrankenPHP runtimes.
# The exact tag is still republished with each PHP patch and Debian security update,
# which a rebuild picks up on purpose.
#
# After any bump: align `config.platform.php` in composer.json on the image PHP version,
# run `make ci`, then check the prod image starts and answers `GET /ready`.
FROM dunglas/frankenphp:1.13.6-php8.5 AS base-platform

## ==============================================

# Set timezone
ENV TZ=UTC




# Dedicated FrankenPHP requirements
RUN apt-get update && apt-get install -y --no-install-recommends \
	acl \
	file \
	gettext \
	git \
	&& rm -rf /var/lib/apt/lists/*


ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

RUN install-php-extensions \
    intl \
    pdo_pgsql \
    opcache \
    apcu \
    zip \
;


# FrankenPHP base config
ENV SERVER_NAME=":80"
ENV PHP_INI_SCAN_DIR=":$PHP_INI_DIR/app.conf.d"

COPY --link infrastructure/docker/frankenphp/conf.d/10-app.ini $PHP_INI_DIR/app.conf.d/

HEALTHCHECK --start-period=60s CMD curl -f http://localhost:2019/metrics || exit 1


WORKDIR /app
VOLUME /app/var/

## ========================================
# Use platform to avoid issues with required php extensions, but should be replaced by official composer image
FROM base-platform AS base-vendors
## ========================================

COPY --from=composer:2.11.0 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_HOME="/tmp/composer"
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./

## =================================
FROM base-vendors AS prod-vendors
## =================================

RUN composer install \
    --no-autoloader \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --no-dev

COPY src src

RUN composer dump-autoload \
    --classmap-authoritative \
    --no-interaction \
    --no-scripts \
    --no-dev

## =================================
FROM base-vendors AS test-vendors
## =================================

RUN composer install \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts

## ==============================================
FROM base-platform AS test
## ==============================================

ENV APP_ENV=test

RUN install-php-extensions \
    pcov

COPY --from=test-vendors /app/vendor vendor

COPY bin bin
COPY public public
COPY config config
COPY .env .env.test phpunit.dist.xml phpstan.dist.neon .php-cs-fixer.dist.php ./
COPY tests tests
COPY src src
COPY migrations migrations
COPY deptrac.yaml ./
COPY infection.json5 ./
COPY composer.json ./

## ==============================================
FROM base-platform AS dev
## ==============================================


ENV FRANKENPHP_WORKER_CONFIG=watch

RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY --link infrastructure/docker/frankenphp/conf.d/20-app.dev.ini $PHP_INI_DIR/app.conf.d/


RUN install-php-extensions xdebug-^3

RUN install-php-extensions \
    pcov

ENV APP_ENV=dev

COPY --from=test-vendors /app/vendor vendor

COPY bin bin
COPY public public
COPY config config
COPY src src

# Symfony bootEnv() exige un fichier dotenv au démarrage (bin/console, php-fpm).
# Comme le stage prod, on fournit un .env.local.php vide : il satisfait Symfony
# sans baker aucune valeur. La config vient des variables d'env injectées à
# l'exécution (bind-mount et compose en local).
# https://symfony.com/doc/current/configuration.html#configuring-environment-variables-in-production
RUN echo "<?php return [];" >.env.local.php

RUN mkdir -p var/cache var/log && chown -R www-data:www-data /app/var/

## ==============================================
FROM base-vendors AS prod
## ==============================================


RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --link infrastructure/docker/frankenphp/conf.d/20-app.prod.ini $PHP_INI_DIR/app.conf.d/


ENV APP_ENV=prod

COPY --from=prod-vendors /app/vendor vendor

COPY bin bin
COPY public public
COPY config config
COPY src src
COPY migrations migrations
# https://symfony.com/doc/current/configuration.html#configuring-environment-variables-in-production
RUN echo "<?php return [];" >.env.local.php

RUN bin/console cache:warmup --no-debug 


