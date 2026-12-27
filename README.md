# UrbanBNB

Homestay marketplace for Northeast India: guest site, host dashboard, Filament admin (`/admin`), and a versioned JSON API (`/api/v1`) for the mobile app. Payments are collected with Razorpay and held in escrow; hosts are paid out with RazorpayX (or Razorpay Route) 24 hours after check-in.

## Stack

Laravel 12 · PHP 8.2+ · MySQL · Redis (queue) · Filament 3 · Sanctum · Firebase auth (php-jwt). Tailwind is built ahead: after changing classes in a view, run `npm install` once, then `npm run css`, and commit `public/css/site.css`. The server itself needs no Node.

## Setup

```bash
composer install
cp .env.example .env          # production: start from .env.production.example
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan db:seed           # pages; demo data too when APP_ENV is not production
php artisan filament:assets
```

Run a queue worker (`php artisan queue:work --queue=escrow,default`) and add the scheduler to cron:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

## Tests

```bash
php artisan test --parallel
```

They use an in-memory SQLite database. GitHub runs them on every pull request.

## Deploying

From this folder, package what is on GitHub and send it to the server:

```bash
git fetch origin
git -c core.autocrlf=false archive --format=tar.gz -o release.tgz origin/master
scp release.tgz USER@SERVER:release.tgz
```

Then, in the site folder on the server: `bash deploy.sh ~/release.tgz`. It backs up first, checks the
main pages afterwards, and puts the old version back by itself if one of them fails.

## Tracing a problem

Every response has an `X-Request-Id`, and the error page shows it. Search `storage/logs` for that ID.
The slowest pages (P95) are on the admin dashboard.
