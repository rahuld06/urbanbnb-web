<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Jobs\ReleaseEscrowPayout;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Services\Escrow\EscrowService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Two passes:
 *   1. Evaluate check-ins: confirmed stays whose scheduled arrival has passed but
 *      were never QR-scanned are marked checked-in via the scheduled fallback.
 *   2. Dispatch payout jobs for every held escrow whose release_eligible_at
 *      (arrival + 24h) has passed and that is not frozen. With the RazorpayX
 *      driver this starts an IMPS/NEFT/UPI payout from the admin account;
 *      completion arrives later via webhook or escrow:reconcile-payouts.
 *
 * The command only dispatches; money moves in queued, retryable, unique jobs.
 */
final class ReleaseDueEscrowPayouts extends Command
{
    protected $signature = 'escrow:release-due
        {--dry-run : List what would be released without dispatching}
        {--limit=500 : Maximum payouts to dispatch in one run}';

    protected $description = 'Evaluate arrivals and release escrow to hosts once their hold period ends';

    public function handle(EscrowService $escrow): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = (int) $this->option('limit');

        // ── Pass 1: arrivals ────────────────────────────────────────────────
        $arrivals = 0;
        Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('checked_in_at')
            ->where('scheduled_arrival_at', '<=', now())
            ->whereHas('escrowTransaction', fn ($q) => $q->where('status', EscrowStatus::HeldInEscrow))
            ->with('escrowTransaction')
            ->chunkById(200, function ($bookings) use ($escrow, $dryRun, &$arrivals) {
                foreach ($bookings as $booking) {
                    $arrivals++;
                    if ($dryRun) {
                        continue;
                    }
                    try {
                        // Keeps release_eligible_at at scheduled arrival + 24h, since the
                        // guest did not verify an earlier or later arrival.
                        $booking->forceFill([
                            'status' => BookingStatus::CheckedIn,
                            'check_in_method' => 'scheduled_fallback',
                        ])->save();
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        // ── Pass 2: payouts ─────────────────────────────────────────────────
        $due = EscrowTransaction::query()
            ->dueForRelease()
            ->whereDoesntHave('disputes', fn ($q) => $q->whereIn('status', ['open', 'under_review']))
            ->where(fn ($q) => $q->whereNull('failure_code')->orWhere('failure_code', '!=', 'MANUAL_REVIEW_REQUIRED'))
            ->where('release_attempts', '<', (int) config('escrow.max_release_attempts'))
            ->orderBy('release_eligible_at')
            ->limit($limit)
            ->get();

        $rows = [];
        foreach ($due as $tx) {
            $rows[] = [$tx->reference, $tx->release_eligible_at?->toDateTimeString(), number_format($tx->host_payout_minor / 100, 2), number_format($tx->platform_commission_minor / 100, 2)];
            if (! $dryRun) {
                ReleaseEscrowPayout::dispatch($tx);
            }
        }

        $this->info(sprintf('%s: %d arrivals evaluated, %d payouts %s.',
            $dryRun ? 'DRY RUN' : 'Done', $arrivals, count($rows), $dryRun ? 'eligible' : 'dispatched'));

        if ($rows !== []) {
            $this->table(['Escrow', 'Eligible since (UTC)', 'Host payout', 'Commission'], $rows);
        }

        return self::SUCCESS;
    }
}
