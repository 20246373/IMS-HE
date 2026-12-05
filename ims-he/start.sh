#!/bin/sh
set -e
cd /app

# Listen on the port the platform gives us (Railway sets PORT), default 8080.
export SERVER_NAME=":${PORT:-8080}"

# storage/app may be a persistent Volume (see Dockerfile): add the bundled sample photos and folders if they are
# missing, without overwriting anything uploaded since (cp -n never replaces an existing file).
mkdir -p storage/app/public storage/app/private
cp -an /opt/storage-app-seed/. storage/app/ 2>/dev/null || true

php artisan storage:link 2>/dev/null || true
php artisan migrate --force
# A new or reset database gets the sample products, categories and demo accounts; existing data is left alone.
php artisan db:seed-if-empty
php artisan optimize

# exec so FrankenPHP becomes the main process
exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
