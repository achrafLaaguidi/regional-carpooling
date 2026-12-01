#!/bin/sh
set -eu
secret=${APP_SECRET:-}

if [ "${APP_ENV:-}" != prod ] || [ "${APP_DEBUG:-}" != 0 ] || [ "${#secret}" -lt 32 ] || [ -z "${DATABASE_URL:-}" ]; then
    echo 'Configuration Docker invalide : environnement prod sans debug, APP_SECRET et DATABASE_URL requis.' >&2
    exit 1
fi

if [ "${1:-}" = apache2-foreground ]; then
    php bin/console cache:warmup --no-interaction
fi

exec docker-php-entrypoint "$@"
