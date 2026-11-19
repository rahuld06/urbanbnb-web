<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\SupportTicket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Checks the things that fail silently.
 *
 * A queue worker that died, a backup that stopped running, a payment stuck
 * mid-flight: none of these throw an error anybody sees. This is run hourly and
 * logs at critical level, which is what an alerting service watches for.
 */
class HealthCheck extends Command
{
    protected $signature = 'health:check {--alert : Log failures at critical level}';

    protected $description = 'Check the queue, backups, storage, and stuck payments';

    public function handle(): int
    {
        $problems = [];

        // Database
        try {
            DB::select('SELECT 1');
            $this->line('database      ok');
        } catch (\Throwable $e) {
            $problems[] = 'Database unreachable: '.$e->getMessage();
        }

        // Cache, which also proves Redis if that is the driver
        try {
            Cache::put('health', 1, 10);
            Cache::get('health') === 1
                ? $this->line('cache         ok')
                : $problems[] = 'Cache wrote but did not read back';
        } catch (\Throwable $e) {
            $problems[] = 'Cache failing: '.$e->getMessage();
        }

        // A queue that stopped means no emails and no payouts, silently
        try {
            $pending = DB::table('jobs')->count();
            $oldest = DB::table('jobs')->min('created_at');
            $stuck = $oldest && (time() - (int) $oldest) > 900;

            $this->line("queue         {$pending} waiting".($stuck ? ' — OLDEST OVER 15 MINUTES' : ''));

            if ($stuck) {
                $problems[] = 'Queue is backed up: the oldest job has waited over 15 minutes. '
                    .'The worker is probably not running.';
            }
        } catch (\Throwable $e) {
            $this->line('queue         not using the database driver, skipped');
        }

        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $this->line("failed jobs   {$failed} in the last day");
        if ($failed > 10) {
            $problems[] = "{$failed} jobs failed in the last 24 hours.";
        }

        // Backups
        $backups = glob(storage_path('app/backups/urbanbnb-*.sql.gz')) ?: [];
        $newest = $backups ? max(array_map('filemtime', $backups)) : 0;
        $age = $newest ? round((time() - $newest) / 3600) : null;

        $this->line('backups       '.count($backups).' files'.($age !== null ? ", newest {$age}h old" : ''));
        if ($age === null || $age > 36) {
            $problems[] = 'No database backup in the last 36 hours.';
        }

        // Storage writability: photo and document uploads fail without it
        try {
            Storage::disk('public')->put('health.txt', (string) time());
            Storage::disk('public')->delete('health.txt');
            $this->line('storage       ok');
        } catch (\Throwable $e) {
            $problems[] = 'Public storage is not writable: '.$e->getMessage();
        }

        // Money stuck mid-flight
        $stuckPayouts = EscrowTransaction::query()
            ->where('status', 'payout_processing')
            ->where('updated_at', '<', now()->subHours(6))
            ->count();
        if ($stuckPayouts > 0) {
            $problems[] = "{$stuckPayouts} payouts have been processing for over 6 hours.";
        }

        $unanswered = Booking::query()
            ->where('status', 'requested')
            ->where('host_response_due_at', '<', now())
            ->count();
        if ($unanswered > 0) {
            $problems[] = "{$unanswered} booking requests are past their deadline and were not expired. "
                .'The scheduler may not be running.';
        }

        $urgentTickets = SupportTicket::query()
            ->where('priority', 'urgent')
            ->where('awaiting_staff', true)
            ->where('created_at', '<', now()->subHours(4))
            ->count();
        if ($urgentTickets > 0) {
            $problems[] = "{$urgentTickets} urgent support tickets have waited over 4 hours.";
        }

        $this->newLine();

        if ($problems === []) {
            $this->info('Everything looks healthy.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error('• '.$problem);
        }

        if ($this->option('alert')) {
            Log::critical('Health check failed', ['problems' => $problems]);
        }

        return self::FAILURE;
    }
}
