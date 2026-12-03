#!/bin/bash
set -e

# Configuration comes from environment variables (compose env_file / secrets),
# not from a .env baked into the image.
if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

php artisan storage:link 2>/dev/null || true
php artisan migrate --force
php artisan optimize

# Cache files were written as root; hand them back to the runtime user.
chown -R www-data:www-data storage bootstrap/cache

exec supervisord -c /etc/supervisor/conf.d/supervisord.production.conf
