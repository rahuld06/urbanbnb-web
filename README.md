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

Tests use Pest and need a MySQL test database (some migrations use MySQL-only `ALTER ... MODIFY`).

```bash
composer require --dev pestphp/pest pestphp/pest-plugin-laravel -W
./vendor/bin/pest
```
