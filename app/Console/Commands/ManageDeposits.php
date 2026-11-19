<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EscrowTransaction;
use App\Models\User;
use App\Services\Deposits\DepositService;
use Illuminate\Console\Command;

/**
 * Security-deposit housekeeping.
 *
 *   php artisan deposits:run                      return deposits whose claim window has closed (scheduled hourly)
 *   php artisan deposits:run --claims             list open claims and awards still to be paid to hosts
 *   php artisan deposits:run --resolve=ESC-123-IN --award=1500 --admin=1 --note="..."
 *   php artisan deposits:run --paid=ESC-123-IN    mark an awarded amount as sent to the host
 */
class ManageDeposits extends Command
{
    protected $signature = 'deposits:run
        {--claims : List open claims and unpaid awards}
        {--resolve= : Escrow reference of a claim to decide}
        {--award=0 : Rupees awarded to the host (the rest goes back to the guest)}
        {--admin= : Admin user id taking the decision}
        {--note= : Reason, kept in the ledger}
        {--paid= : Escrow reference whose awarded amount has been sent to the host}';

    protected $description = 'Return, decide and track security deposits';

    public function handle(DepositService $deposits): int
    {
        if ($ref = $this->option('paid')) {
            $e = EscrowTransaction::query()->where('reference', $ref)->firstOrFail();
            $e->forceFill(['deposit_award_paid_at' => now()])->save();
            $this->info("Marked the ₹".number_format($e->deposit_awarded_minor / 100, 2)." award on {$ref} as paid to the host.");

            return self::SUCCESS;
        }

        if ($ref = $this->option('resolve')) {
            $admin = User::query()->findOrFail((int) $this->option('admin'));
            abort_unless($admin->isAdmin(), 403, 'That user is not an admin.');
            $note = trim((string) $this->option('note'));

            if ($note === '') {
                $this->error('A --note is required: the reason is kept in the ledger.');

                return self::FAILURE;
            }

            $e = EscrowTransaction::query()->where('reference', $ref)->firstOrFail();
            $award = (int) round(((float) $this->option('award')) * 100);
            $e = $deposits->resolve($e, $admin, $award, $note);

            $this->info("Settled {$ref}: ₹".number_format($e->deposit_returned_minor / 100, 2).' back to the guest, ₹'
                .number_format($e->deposit_awarded_minor / 100, 2).' awarded to the host.');
            if ($e->deposit_awarded_minor > 0) {
                $this->warn('The awarded amount is NOT paid automatically. Send it to the host, then run --paid='.$ref);
            }

            return self::SUCCESS;
        }

        if ($this->option('claims')) {
            $rows = EscrowTransaction::query()
                ->where(fn ($q) => $q->where('deposit_status', 'claimed')
                    ->orWhere(fn ($w) => $w->where('deposit_awarded_minor', '>', 0)->whereNull('deposit_award_paid_at')))
                ->with('host')->get()
                ->map(fn ($e) => [$e->reference, $e->deposit_status, $e->host->name,
                    number_format($e->deposit_claim_minor / 100), number_format($e->deposit_awarded_minor / 100),
                    $e->deposit_award_paid_at ? 'paid' : ($e->deposit_awarded_minor > 0 ? 'TO PAY' : '-'),
                    mb_substr((string) $e->deposit_claim_reason, 0, 60)]);

            $this->table(['Escrow', 'Deposit', 'Host', 'Claimed ₹', 'Awarded ₹', 'Payout', 'Reason'], $rows->all());

            return self::SUCCESS;
        }

        $result = $deposits->returnDue();
        $this->info("Deposits returned: {$result['returned']}, failed: {$result['failed']}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
