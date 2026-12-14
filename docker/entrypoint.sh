#!/usr/bin/env bash
set -e

export PORT="${PORT:-8080}"

# Render Nginx config with dynamic Render PORT
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/http.d/default.conf

# Ensure storage & cache permissions
mkdir -p /var/www/html/storage/app/public \
         /var/www/html/storage/framework/cache \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure public/storage symlink exists
if [ ! -L /var/www/html/public/storage ]; then
    php artisan storage:link --force || true
fi

# Laravel package discovery & caches
php artisan package:discover --ansi || true

if [ -n "${APP_KEY:-}" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
fi

# Run migrations & optional seeders in the background after supervisord binds $PORT
# so Render Free Tier health/port checks do not restart the container mid-seed
if [ "${RUN_MIGRATIONS:-false}" = "true" ] || [ "${RUN_SEEDERS:-false}" = "true" ]; then
    (
        sleep 2
        if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
            php artisan migrate --force
        fi
        if [ "${RUN_SEEDERS:-false}" = "true" ]; then
            php artisan db:seed --class="${SEEDER_CLASS:-DatabaseSeeder}" --force
        fi
    ) &
fi

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
