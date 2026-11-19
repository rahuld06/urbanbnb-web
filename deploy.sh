#!/usr/bin/env bash
# Run from the site folder over SSH:  bash deploy.sh
# Set PHP to your site's PHP binary if it is not the system one, e.g.
#   PHP=/opt/php83/bin/php bash deploy.sh
set -e
PHP="${PHP:-php}"
[ -f .env ] || { echo "Create .env first (copy .env.urbanbnb and fill it in)."; exit 1; }
grep -q '^APP_KEY=base64' .env || $PHP artisan key:generate --force
$PHP artisan migrate --force
$PHP artisan storage:link || true
$PHP artisan db:seed --class=PageSeeder --force
$PHP artisan filament:assets
$PHP artisan optimize:clear
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache
chmod -R ug+rwX storage bootstrap/cache
$PHP artisan health:check || true
echo "Done. Open https://urbanbnb.in"
