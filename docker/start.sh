#!/usr/bin/env sh
set -e

PORT="${PORT:-10000}"

# Bind Apache to Render's dynamic $PORT
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure runtime storage directories exist and are writable
mkdir -p \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure storage symlink exists
php /var/www/html/artisan storage:link --no-interaction >/dev/null 2>&1 || true

# Rebuild Laravel caches with live runtime environment variables
php /var/www/html/artisan config:cache --no-interaction
php /var/www/html/artisan route:cache --no-interaction
php /var/www/html/artisan view:cache --no-interaction

# Run pending database migrations on startup unless explicitly disabled
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php /var/www/html/artisan migrate --force --no-interaction
fi

# Optionally seed initial records when explicitly enabled
if [ "${RUN_SEED:-false}" = "true" ]; then
    php /var/www/html/artisan db:seed --force --no-interaction
fi

exec apache2-foreground
