FROM composer/composer:2-bin@sha256:d3e0428ae2845c9a97ffc106720a3eacd8316729f976b760b29c226a84fce6af AS composer

FROM dunglas/frankenphp:1.14.2-php8.4-bookworm@sha256:984d856f4e0e356d60a1e0f62f54dd41c06abc65613ddda809ad0d7258599f50 AS base

# apt upgrade: la base può restare indietro sui point update Debian; il gate
# Trivy della CI blocca le HIGH/CRITICAL con fix disponibile, quindi ogni
# build allinea i pacchetti di sistema alle versioni corrette.
RUN apt update && apt -y upgrade && apt -y install \
    unzip && \
    rm -rf /var/lib/apt/lists/*

RUN install-php-extensions \
    opcache \
    mbstring \
    intl \
    dom \
    ctype \
    curl \
    phar \
    openssl \
    xml \
    xmlwriter \
    simplexml \
    pdo \
    pdo_mysql

ENV LC_ALL=C.UTF-8

#
# Development
#

FROM base AS dev
ARG USER_ID=10001
ARG GROUP_ID=10001
ARG USER_NAME=appuser
ARG GROUP_NAME=appuser

RUN install-php-extensions \
    xdebug

COPY --from=composer /composer /usr/bin/composer

# Based on https://frankenphp.dev/docs/docker/#running-as-a-non-root-user
RUN \
	groupadd --gid ${GROUP_ID} ${GROUP_NAME}; \
    useradd --gid ${GROUP_ID} --uid ${USER_ID} ${GROUP_NAME}; \
	# Add additional capability to bind to port 80 and 443 \
	setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
	# Give write access to /data/caddy and /config/caddy \
	chown -R ${USER_NAME}:${GROUP_NAME} /data/caddy && chown -R ${USER_NAME}:${GROUP_NAME} /config/caddy
USER ${USER_NAME}

#
# Production
#

FROM base AS prod-builder
COPY --from=composer /composer /usr/bin/composer
COPY . /app
RUN --mount=type=cache,target=/tmp/cache \
    composer install --no-dev --no-progress --no-interaction --classmap-authoritative && \
    rm composer.lock composer.json

FROM base AS prod
ENV APP_ENV=prod \
    SERVER_ROOT=/app/public
COPY --from=prod-builder --chown=www-data:www-data /app /app
RUN mkdir -p /app/runtime /data/caddy /config/caddy && \
    chown -R www-data:www-data /app/runtime /data/caddy /config/caddy
HEALTHCHECK --interval=30s --timeout=10s --start-period=20s --retries=3 \
    CMD curl -fsS --max-time 5 -H 'X-Forwarded-Proto: https' http://127.0.0.1/login > /dev/null || exit 1
USER www-data
