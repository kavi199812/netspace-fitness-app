#!/usr/bin/env bash
# Run this ON THE SERVER, inside the project folder, after the new code is there:
#   bash deploy.sh
# It installs PHP packages, updates the database and rebuilds Laravel's caches.
# (The JavaScript is built on your own computer and committed in public/build, so no Node is needed here.)
set -euo pipefail

cd "$(dirname "$0")"

if [ ! -f .env ]; then
    echo "No .env file here. Copy .env.production.example to .env and fill it in first." >&2
    exit 1
fi

composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize
echo "Deployed."
