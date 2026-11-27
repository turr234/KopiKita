#!/usr/bin/env sh
set -e

cd /var/www/html

# Ensure writable Laravel directories exist (important when storage is a mounted volume)
mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Ensure public/storage symlink points to storage/app/public
if [ ! -L public/storage ]; then
    rm -rf public/storage
    php artisan storage:link --no-interaction || true
fi

# Wait for MySQL when DB_CONNECTION is mysql
if [ "${DB_CONNECTION:-mysql}" = "mysql" ] && [ -n "${DB_HOST:-}" ]; then
    echo "Waiting for MySQL at ${DB_HOST}:${DB_PORT:-3306}..."
    ATTEMPTS=0
    MAX_ATTEMPTS=30
    until php -r '
        $host = getenv("DB_HOST") ?: "db";
        $port = (int) (getenv("DB_PORT") ?: 3306);
        $db   = getenv("DB_DATABASE") ?: "kopikita";
        $user = getenv("DB_USERNAME") ?: "root";
        $pass = getenv("DB_PASSWORD") ?: "";
        try {
            new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' >/dev/null 2>&1; do
        ATTEMPTS=$((ATTEMPTS + 1))
        if [ "$ATTEMPTS" -ge "$MAX_ATTEMPTS" ]; then
            echo "MySQL did not become ready in time." >&2
            exit 1
        fi
        sleep 2
    done
    echo "MySQL is ready."
fi

# Only run artisan bootstrap tasks for the main php-fpm container
if [ "${1:-php-fpm}" = "php-fpm" ]; then
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        php artisan migrate --force --no-interaction
    fi

    if [ "${RUN_SEEDERS:-false}" = "true" ]; then
        php artisan db:seed --force --no-interaction
    fi

    if [ "${APP_ENV:-production}" = "production" ] && [ -n "${APP_KEY:-}" ]; then
        php artisan config:cache --no-interaction
        php artisan route:cache --no-interaction
        php artisan view:cache --no-interaction
    else
        php artisan config:clear --no-interaction || true
    fi
fi

exec "$@"
