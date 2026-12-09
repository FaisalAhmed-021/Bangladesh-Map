#!/bin/sh
set -e

PORT="${PORT:-10000}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force

# Seed only a completely empty database (yours is already filled).
COUNT="$(php artisan tinker --execute='echo \App\Models\Division::count();' | tail -n 1)"
if [ "$COUNT" = "0" ]; then
    php artisan db:seed --force
fi

exec apache2-foreground