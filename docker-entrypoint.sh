#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"
sed -ri -e "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri -e "s/:80/:${PORT}/g" /etc/apache2/sites-available/000-default.conf

mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache database

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "$DB_PATH")"
    touch "$DB_PATH"
fi

chown -R www-data:www-data storage bootstrap/cache database

php artisan storage:link || true
php artisan migrate --force
php artisan db:seed --class=AdminSeeder --force

# Seed demo store data only when the database has no categories yet
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
if (\App\Models\Category::count() === 0) {
    Illuminate\Support\Facades\Artisan::call("db:seed", ["--class" => "StoreSeeder", "--force" => true]);
}
'

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
