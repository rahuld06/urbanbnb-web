<?php

declare(strict_types=1);

namespace App\Filament\Resources\SecurityDepositResource\Pages;

use App\Filament\Resources\SecurityDepositResource;
use App\Models\EscrowTransaction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/** One tab per question: what needs a decision, what we owe hosts, what is still held. */
class ListSecurityDeposits extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = SecurityDepositResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }

    public function getTabs(): array
    {
        // Filament passes the query by the parameter name $query, so keep that name.
        $claims = fn (Builder $query) => $query->where('deposit_status', 'claimed');
        $toPay = fn (Builder $query) => $query->where('deposit_awarded_minor', '>', 0)->whereNull('deposit_award_paid_at');
        $held = fn (Builder $query) => $query->where('deposit_status', 'held');
        $count = fn (callable $f) => $f(EscrowTransaction::query()->where('deposit_minor', '>', 0))->count();

        return [
            'claims' => Tab::make('Claims to decide')->modifyQueryUsing($claims)
                ->badge($count($claims))->badgeColor('danger'),
            'to_pay' => Tab::make('Awards to pay hosts')->modifyQueryUsing($toPay)
                ->badge($count($toPay))->badgeColor('warning'),
            'held' => Tab::make('Held')->modifyQueryUsing($held)->badge($count($held)),
            'done' => Tab::make('Settled or returned')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('deposit_status', ['settled', 'returned'])),
            'all' => Tab::make('All'),
        ];
    }
}
