#!/usr/bin/env bash
#
# AraOS API — deploy script (Ubuntu)
# Usage: sudo ./deploy/deploy.sh
#
set -euo pipefail

APP_DIR="/var/www/araos-api"
APP_USER="www-data"
BRANCH="${1:-main}"

echo "==> Pulling latest code (${BRANCH})"
cd "${APP_DIR}"
git fetch origin
git checkout "${BRANCH}"
git pull --ff-only origin "${BRANCH}"

echo "==> Installing Composer deps"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Running migrations"
sudo -u "${APP_USER}" php artisan migrate --force

echo "==> Refreshing storage symlink"
sudo -u "${APP_USER}" php artisan storage:link

echo "==> Clearing caches"
sudo -u "${APP_USER}" php artisan config:clear
sudo -u "${APP_USER}" php artisan route:clear

echo "==> Fixing permissions"
chown -R "${APP_USER}:${APP_USER}" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

echo "==> Restarting queue worker"
systemctl restart araos-api-worker || true

echo "==> Done. Reload PHP-FPM if you changed config: systemctl reload php8.4-fpm"