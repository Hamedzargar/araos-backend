#!/bin/sh
set -eu

cd /var/www/html

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache public

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "==> Waiting for database ${DB_HOST:-db}:${DB_PORT:-5432}"
    for i in $(seq 1 60); do
        if nc -z "${DB_HOST:-db}" "${DB_PORT:-5432}" 2>/dev/null; then
            break
        fi
        sleep 2
    done

    echo "==> Running migrations"
    MIGRATED=0
    for i in $(seq 1 30); do
        if su-exec www-data php artisan migrate --force; then
            MIGRATED=1
            break
        fi
        echo "Migration failed, retrying in 3s..."
        sleep 3
    done

    if [ "$MIGRATED" -ne 1 ]; then
        echo "Migrations failed after 30 attempts." >&2
        exit 1
    fi

    echo "==> Linking storage"
    su-exec www-data php artisan storage:link || true
fi

if [ "${RUN_OPTIMIZE:-false}" = "true" ]; then
    echo "==> Discovering packages"
    su-exec www-data php artisan package:discover --ansi

    echo "==> Caching config/routes/views/events"
    su-exec www-data php artisan config:cache
    su-exec www-data php artisan route:cache
    su-exec www-data php artisan view:cache
    su-exec www-data php artisan event:cache
fi

if [ "$1" = "php-fpm" ]; then
    exec "$@"
fi

exec su-exec www-data "$@"
