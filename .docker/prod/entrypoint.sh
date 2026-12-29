#!/bin/sh
# Entrypoint of the prod image (php and cron services).
set -eu

cd /var/www/app

if [ "${1:-}" = php-fpm ] && ! command -v php-fpm >/dev/null; then
    echo "app-entrypoint: no php-fpm in this image: build the prod target with --build-arg PHP_BASE_IMAGE=php:8.3-fpm-trixie." >&2
    exit 1
fi

# The configuration is the instance's .env, mounted read-only. Without it the
# kernel would silently fall back to .env.dist (dev defaults).
# (Docker creates a directory when a bind-mounted file does not exist.)
if [ ! -f .env ] || [ ! -r .env ]; then
    echo "app-entrypoint: /var/www/app/.env is missing, not a file or not readable by $(id -un)." >&2
    echo "Mount the instance's .env file (see doc/install.serveur.docker.md)." >&2
    exit 1
fi

# Upload directories (vich_uploader.yaml), in the uploads volume. Created
# here rather than in the image (see the Dockerfile); mkdir -p is safe when
# php and cron run it at the same time.
if ! mkdir -p public/uploads/service/logo public/uploads/event; then
    echo "app-entrypoint: cannot create the upload directories: /var/www/app/public/uploads is not writable by $(id -un)." >&2
    echo "Use the uploads named volume of compose.yaml, or give that user write access to the mounted directory." >&2
    exit 1
fi

# var/cache lives in the container: rebuild it for this container's code and
# environment. No database connection is needed (serverVersion is set).
php bin/console cache:warmup --no-interaction >/dev/null

exec "$@"
