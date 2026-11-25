<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EscrowStatus;
use App\Models\EscrowTransaction;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The money position.
 *
 * "Protection balance" is the number that matters most: it is guest money the
 * platform is holding and does not own. If the bank account ever holds less
 * than this figure, something is wrong and it needs finding that day.
 */
class FinancialPosition extends StatsOverviewWidget
{
    public function getHeading(): ?string
    {
        return 'Money';
    }

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    public static function canView(): bool
    {
        // Finance figures are not for a read-only support agent.
        return auth()->user()?->canModerate() ?? false;
    }

    protected function getStats(): array
    {
        $held = (int) EscrowTransaction::query()
            ->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed])
            ->sum('gross_amount_minor');

        // Security deposits outlive the stay: after the host is paid, the deposit
        // is still guest money until it is returned or awarded. gross_amount above
        // already covers deposits on bookings still held, so only add the rest.
        $depositsAfterPayout = (int) EscrowTransaction::query()
            ->whereNotIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed])
            ->whereIn('deposit_status', ['held', 'claimed'])
            ->selectRaw('COALESCE(SUM(deposit_minor - deposit_returned_minor - deposit_awarded_minor), 0) AS total')
            ->value('total');
        $held += $depositsAfterPayout;

        $awardsOwed = EscrowTransaction::query()
            ->where('deposit_awarded_minor', '>', 0)
            ->whereNull('deposit_award_paid_at')
            ->selectRaw('COUNT(*) n, COALESCE(SUM(deposit_awarded_minor),0) total')
            ->first();

        $openClaims = EscrowTransaction::query()->where('deposit_status', 'claimed')->count();

        // GST collected on bookings paid this month (fee GST + room GST, less any handed back),
        // which is owed to the government. Only non-zero once GST-on-top is switched on.
        $gstThisMonth = (int) EscrowTransaction::query()
            ->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost])
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('COALESCE(SUM(tax_minor - tax_refunded_minor), 0) AS total')
            ->value('total');

        $dueNow = EscrowTransaction::query()
            ->where('status', EscrowStatus::HeldInEscrow)
            ->where('release_eligible_at', '<=', now())
            ->selectRaw('COUNT(*) n, COALESCE(SUM(host_payout_minor),0) total')
            ->first();

        $processing = EscrowTransaction::query()
            ->where('status', EscrowStatus::PayoutProcessing)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(host_payout_minor),0) total')
            ->first();

        // Payouts that failed and are sitting with nobody looking at them
        $failedPayouts = EscrowTransaction::query()
            ->where('status', EscrowStatus::HeldInEscrow)
            ->where('release_attempts', '>=', 1)
            ->whereNotNull('failure_code')
            ->count();

        // What we would owe back if every live booking were cancelled today
        $refundLiability = (int) EscrowTransaction::query()
            ->whereIn('status', [EscrowStatus::Authorized, EscrowStatus::HeldInEscrow])
            ->sum('gross_amount_minor');

        $stale = EscrowTransaction::query()
            ->where('status', EscrowStatus::PayoutProcessing)
            ->where('updated_at', '<', now()->subHours(6))
            ->count();

        return [
            Stat::make('Protection balance', '₹'.number_format($held / 100))
                ->description($depositsAfterPayout > 0
                    ? 'guest money we are holding, incl. ₹'.number_format($depositsAfterPayout / 100).' in deposits'
                    : 'guest money we are holding')
                ->color('warning'),

            Stat::make('Deposit awards owed', '₹'.number_format((int) $awardsOwed->total / 100))
                ->description($openClaims > 0
                    ? $openClaims.' claim(s) to decide · '.$awardsOwed->n.' award(s) to pay'
                    : $awardsOwed->n.' award(s) to pay hosts by hand')
                ->color(($awardsOwed->n > 0 || $openClaims > 0) ? 'warning' : 'success')
                ->url(\App\Filament\Resources\SecurityDepositResource::getUrl()),

            Stat::make('Payouts due now', '₹'.number_format((int) $dueNow->total / 100))
                ->description($dueNow->n.' past their hold period')
                ->color($dueNow->n > 0 ? 'warning' : 'success'),

            Stat::make('Payouts in flight', '₹'.number_format((int) $processing->total / 100))
                ->description($processing->n.' sent, awaiting confirmation')
                ->color($stale > 0 ? 'danger' : 'gray'),

            Stat::make('Failed payouts', (string) $failedPayouts)
                ->description($failedPayouts > 0 ? 'need a look' : 'none')
                ->color($failedPayouts > 0 ? 'danger' : 'success'),

            Stat::make('GST collected this month', '₹'.number_format($gstThisMonth / 100))
                ->description(\App\Support\Settings::get('gst_on_top_enabled')
                    ? 'GST on our fee and on stays, to pay to the government'
                    : 'GST on top is switched off')
                ->color('gray'),

            Stat::make('Refund exposure', '₹'.number_format($refundLiability / 100))
                ->description('if every live booking cancelled today')
                ->color('gray'),

            Stat::make('Reconciliation', $stale > 0 ? $stale.' stuck' : 'Clean')
                ->description($stale > 0
                    ? 'processing over 6 hours'
                    : 'hourly sweep, nothing outstanding')
                ->color($stale > 0 ? 'danger' : 'success'),
        ];
    }
}
