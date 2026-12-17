#!/usr/bin/env bash
# Stationery Shop — Linux / macOS पहिलो पटक setup:  bash setup.sh
set -e

echo "[1/7] Package install..."
composer require filament/filament:"^5.0" spatie/laravel-permission mpdf/mpdf picqer/php-barcode-generator -W

echo "[2/7] .env..."
if [ ! -f .env ]; then cp .env.example .env; php artisan key:generate; fi
echo "  .env मा DB_DATABASE / DB_USERNAME / DB_PASSWORD मिलाएर Enter थिच्नुहोस्।"
read -r _

echo "[3/7] Business test (SQLite memory)..."
php artisan test --filter=StationeryWorkflowTest

echo "[4/7] Filament assets..."
php artisan filament:assets

echo "[5/7] Migrate..."
php artisan migrate

echo "[6/7] Seed..."
php artisan db:seed
php artisan storage:link || true

echo "[7/7] Super Admin..."
php artisan app:create-super-admin

echo "सकियो! php artisan serve → http://localhost:8000/admin"
