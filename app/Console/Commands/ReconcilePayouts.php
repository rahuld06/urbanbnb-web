<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EscrowTransaction;
use App\Services\Escrow\EscrowService;
use App\Services\Payments\PaymentManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Webhooks can be missed. Re-reads every payout that has been "processing"
 * for too long and applies the gateway's current status (UTR, failure, reversal).
 */
final class ReconcilePayouts extends Command
{
    protected $signature = 'escrow:reconcile-payouts';

    protected $description = 'Sync in-flight host payouts with the payout gateway';

    public function handle(EscrowService $escrow, PaymentManager $payments): int
    {
        $synced = 0;

        EscrowTransaction::query()
            ->payoutsToReconcile()
            ->with('host.hostProfile', 'booking')
            ->chunkById(100, function ($rows) use ($escrow, $payments, &$synced) {
                foreach ($rows as $tx) {
                    try {
                        $escrow->syncPayout($tx, $payments->payouts($tx->payout_driver)->fetch($tx));
                        $synced++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        $stuck = EscrowTransaction::query()
            ->where('status', 'payout_processing')
            ->where('payout_initiated_at', '<=', now()->subHours(24))
            ->count();

        if ($stuck > 0) {
            // NEFT can take a while, but 24h+ needs a human.
            logger()->channel('escrow')->warning('escrow.payouts_stuck', ['count' => $stuck]);
        }

        $this->info("Reconciled {$synced} payouts; {$stuck} older than 24h.");

        return self::SUCCESS;
    }
}
