#!/bin/sh
set -e
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  attempt=0
  until php artisan migrate --force; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 20 ]; then
      echo "Database did not become ready after 20 attempts." >&2
      exit 1
    fi
    echo "Database not ready; retrying in 3 seconds ($attempt/20)..."
    sleep 3
  done
  php artisan db:seed --force
fi
exec "$@"
