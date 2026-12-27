<?php

use Illuminate\Support\Facades\Schedule;

/*
| Requires one cron entry on the server:
|   * * * * * cd /path/to/current && php artisan schedule:run >> /dev/null 2>&1
*/

// Hourly check of the things that fail quietly: a stopped queue worker, a backup
// that has not run, a payout stuck mid-flight. Logs at critical level.
Schedule::command('health:check --alert')
    ->hourly()
    ->withoutOverlapping();

// Nightly backup, before the day's first bookings. Keeps two weeks locally.
Schedule::command('backup:database')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onFailure(fn () => \Illuminate\Support\Facades\Log::critical('Nightly database backup failed'));

// Photos, avatars and private documents (IDs, chat photos, dispute evidence).
Schedule::command('backup:files')
    ->dailyAt('02:40')
    ->withoutOverlapping()
    ->onFailure(fn () => \Illuminate\Support\Facades\Log::critical('Nightly files backup failed'));

// Copies both backups off the server (Google Drive through rclone).
Schedule::command('backup:offsite')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onFailure(fn () => \Illuminate\Support\Facades\Log::critical('Nightly off-server backup copy failed'));

// Runs every 15 minutes; each feed decides from its own interval whether it is due,
// and failing feeds back off on their own.
Schedule::command('calendar:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Hourly, because payouts are promised hours after check-out (see PayoutTiming) and a daily
// sweep could make that 48. The command is idempotent.
$release = Schedule::command('escrow:release-due')
    ->hourly()
    ->timezone('UTC')
    ->withoutOverlapping(30)
    ->onOneServer();

// config(), not env(): env() returns null once `config:cache` has run.
if ($alertEmail = config('escrow.admin_alert_email')) {
    $release->emailOutputOnFailure($alertEmail);
}

// Missed-webhook safety net for bank payouts (UTR / failures / reversals).
Schedule::command('escrow:reconcile-payouts')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('bookings:expire-stale')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Returns security deposits once the host's claim window has closed.
Schedule::command('deposits:run')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Once a day, mid-morning in India: nudges for reviews that are still missing.
Schedule::command('reviews:remind')
    ->dailyAt('10:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::call(fn () => \App\Support\PageSpeed::prune())->daily();
