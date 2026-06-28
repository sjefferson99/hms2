#!/bin/sh

cd /hms

# Copy docker-specific .env if none exists
if [ ! -f /hms/.env ]; then
    echo "No .env found, copying .env.docker"
    cp /hms/.env.docker /hms/.env
fi

# Ensure directories the web process (nobody) and artisan need to write to are accessible
chmod -R 777 storage bootstrap/cache public

# Install PHP dependencies from lock file
composer install --no-security-blocking

# Only generate app key if not already set
if grep -q "^APP_KEY=$" /hms/.env; then
    php artisan key:generate
fi

php artisan make:cache-table || true
php artisan migrate --force
php artisan doctrine:migration:refresh -n
php artisan hms:database:refresh-views
php artisan hms:database:refresh-procedures
php artisan permissions:defaults
php artisan meta:sync
php artisan db:seed --force
yes | php artisan passport:install || true
yes | php artisan ziggy:generate
