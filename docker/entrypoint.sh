#!/bin/sh
set -e

cd /var/www/html

PORT="${PORT:-8080}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p \
    storage/app/backups \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    database

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "${DB_FILE}")"
    touch "${DB_FILE}"
    chown -R www-data:www-data "$(dirname "${DB_FILE}")"
fi

chown -R www-data:www-data storage bootstrap/cache database

su --preserve-environment -s /bin/sh www-data -c '
set -e
php artisan package:discover --ansi --no-interaction
php artisan config:clear --no-interaction
php artisan migrate --force --no-interaction

DEVICE_COUNT=$(php -r "require \"vendor/autoload.php\"; \$app = require \"bootstrap/app.php\"; \$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo App\\Models\\Device::query()->count();")
if [ "${DEVICE_COUNT}" = "0" ]; then
    echo "[entrypoint] Seeding initial application data..."
    php artisan db:seed --force --no-interaction
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction
'

su --preserve-environment -s /bin/sh www-data -c '
if [ -n "${THINGSPEAK_CHANNEL_ID:-}" ]; then
    READING_COUNT=$(php -r "require \"vendor/autoload.php\"; \$app = require \"bootstrap/app.php\"; \$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo App\\Models\\TelemetryReading::query()->count();")
    if [ "${READING_COUNT}" = "0" ]; then
        echo "[worker] Starting ThingSpeak backfill (--raw-hours=${AEROMONITOR_BACKFILL_RAW_HOURS:-72})..."
        php artisan aeromonitor:backfill --raw-hours="${AEROMONITOR_BACKFILL_RAW_HOURS:-72}" --no-interaction || true
    fi
fi

while true; do
    sleep 60
    php artisan schedule:run --no-interaction >/dev/null 2>&1 || true
done
' &

exec apache2-foreground
