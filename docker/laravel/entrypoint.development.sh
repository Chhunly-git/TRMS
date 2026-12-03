#!/bin/bash
set -e

composer install --no-interaction
npm install

# Only create a key when none is set; regenerating on every start
# would invalidate sessions and anything encrypted with the old key.
if ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
    php artisan key:generate
fi

php artisan migrate --force
php artisan storage:link 2>/dev/null || true

exec supervisord -c /etc/supervisor/conf.d/supervisord.development.conf
