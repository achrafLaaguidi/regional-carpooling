# syntax=docker/dockerfile:1
FROM php:8.2.36-apache-bookworm@sha256:0937763605b7a1fa3070dc0682fe367b5974e3eb6aba2d3a44bb5f8b3469c93f AS php-base
RUN sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources \
 && apt-get update \
 && apt-get upgrade -y --no-install-recommends \
 && apt-get install -y --no-install-recommends libicu-dev libonig-dev unzip \
 && docker-php-ext-install -j2 pdo_mysql intl mbstring opcache \
 && apt-mark manual libicu72 libonig5 \
 && apt-get purge -y --auto-remove libicu-dev libonig-dev \
 && rm -rf /var/lib/apt/lists/*

FROM composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 AS composer-bin

FROM node:24.16.0-bookworm-slim@sha256:2c87ef9bd3c6a3bd4b472b4bec2ce9d16354b0c574f736c476489d09f560a203 AS frontend
WORKDIR /assets-build
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --ignore-scripts --no-fund --no-audit
COPY assets assets
COPY templates templates
COPY public/styles public/styles
RUN npm run build && npm run check:css && node --test assets/navigation.test.mjs

FROM php-base AS build
WORKDIR /app
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock symfony.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY .env .env.prod ./
COPY bin/console bin/console
COPY config config
COPY migrations migrations
COPY public public
COPY --from=frontend /assets-build/public/styles/app.css public/styles/app.css
COPY src src
COPY templates templates
COPY translations translations
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts --no-interaction \
 && php bin/console assets:install public --no-interaction \
 && rm -rf var

FROM php-base AS test
WORKDIR /app
ENV APP_ENV=test COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock symfony.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache composer install --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY .env .env.test phpunit.dist.xml ./
COPY bin bin
COPY config config
COPY migrations migrations
COPY public public
COPY --from=frontend /assets-build/public/styles/app.css public/styles/app.css
COPY src src
COPY templates templates
COPY translations translations
COPY tests tests
RUN composer dump-autoload --no-scripts --no-interaction
CMD ["php", "bin/phpunit"]

FROM php-base AS runtime
# Runtime does not compile PHP extensions; remove inherited build tooling and headers.
RUN apt-get update \
 && apt-get purge -y --auto-remove $PHPIZE_DEPS linux-libc-dev \
 && rm -rf /var/lib/apt/lists/* \
 && php -m \
 && apache2ctl -t
WORKDIR /app
ENV APP_ENV=prod APP_DEBUG=0
COPY --from=build /app /app
COPY docker/app/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/app/production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY --chmod=0755 docker/app/entrypoint.sh /usr/local/bin/carpool-entrypoint
RUN printf 'Listen 8080\n' > /etc/apache2/ports.conf \
 && printf 'ServerName localhost\n' > /etc/apache2/conf-available/server-name.conf \
 && a2enmod headers \
 && a2enconf server-name \
 && chmod -R a+rX /app \
 && install -d -o www-data -g www-data -m 0750 /app/var/cache /app/var/log /app/var/sessions /app/var/share \
 && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=4s --start-period=20s --retries=5 \
 CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/healthz", false, stream_context_create(["http" => ["timeout" => 3]])) === "ok\n" ? 0 : 1);'
ENTRYPOINT ["carpool-entrypoint"]
CMD ["apache2-foreground"]
