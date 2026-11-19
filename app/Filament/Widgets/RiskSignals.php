<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EscrowStatus;
use App\Filament\Resources\MessageResource;
use App\Filament\Resources\UserResource;
use App\Models\EscrowTransaction;
use App\Models\Message;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Risk, from the signals that genuinely exist.
 *
 * There is no fraud engine and no chargeback feed yet, so those are shown as
 * not tracked rather than as a reassuring zero. A dashboard that reports "0
 * fraud alerts" when nothing is looking for fraud is worse than no dashboard.
 */
class RiskSignals extends StatsOverviewWidget
{
    public function getHeading(): ?string
    {
        return 'Risk';
    }

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 5;
    }

    public static function canView(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    protected function getStats(): array
    {
        $flaggedMessages = Message::query()
            ->whereNotNull('flags')
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $offPlatform = Message::query()
            ->whereJsonContains('flags', 'off_platform_payment')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $failedPayments = EscrowTransaction::query()
            ->whereIn('status', [EscrowStatus::Failed, EscrowStatus::Voided])
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $frozen = EscrowTransaction::query()->where('status', EscrowStatus::Disputed)->count();

        $suspended = User::query()->whereNotNull('suspended_at')->count();

        return [
            Stat::make('Flagged messages', (string) $flaggedMessages)
                ->description('last 7 days')
                ->color($flaggedMessages > 0 ? 'warning' : 'success')
                ->url(MessageResource::getUrl()),

            Stat::make('Off-platform payment attempts', (string) $offPlatform)
                ->description('last 30 days')
                ->color($offPlatform > 0 ? 'danger' : 'success')
                ->url(MessageResource::getUrl()),

            Stat::make('Failed payments', (string) $failedPayments)
                ->description('last 7 days')
                ->color($failedPayments > 3 ? 'warning' : 'gray'),

            Stat::make('Frozen transactions', (string) $frozen)
                ->description('disputed or locked')
                ->color($frozen > 0 ? 'danger' : 'success'),

            Stat::make('Suspended accounts', (string) $suspended)
                ->url(UserResource::getUrl()),

            Stat::make('Fraud scoring', 'Not tracked')
                ->description('no risk engine is running yet')
                ->color('gray'),

            Stat::make('Chargebacks', 'Not tracked')
                ->description('needs the gateway dispute feed')
                ->color('gray'),
        ];
    }
}
