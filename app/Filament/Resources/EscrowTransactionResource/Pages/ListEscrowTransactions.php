<?php

namespace App\Filament\Resources\EscrowTransactionResource\Pages;

use App\Enums\EscrowStatus;
use App\Filament\Resources\EscrowTransactionResource;
use App\Models\EscrowTransaction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

/**
 * One screen, several questions. Each tab is a question finance actually asks:
 * what is held, what is owed now, what is in flight, what came back.
 */
class ListEscrowTransactions extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = EscrowTransactionResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }

    public function getTabs(): array
    {
        $count = fn (callable $filter) => $filter(EscrowTransaction::query())->count();

        return [
            'held' => Tab::make('Held')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::HeldInEscrow))
                ->badge($count(fn ($q) => $q->where('status', EscrowStatus::HeldInEscrow)))
                ->badgeColor('warning'),

            'due' => Tab::make('Due for payout')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::HeldInEscrow)
                    ->where('release_eligible_at', '<=', now()))
                ->badge($count(fn ($q) => $q->where('status', EscrowStatus::HeldInEscrow)
                    ->where('release_eligible_at', '<=', now())))
                ->badgeColor('danger'),

            'in_flight' => Tab::make('Payouts in flight')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::PayoutProcessing))
                ->badge($count(fn ($q) => $q->where('status', EscrowStatus::PayoutProcessing))),

            'released' => Tab::make('Paid out')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::ReleasedToHost)),

            'refunded' => Tab::make('Refunded')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::RefundedToCustomer)),

            'frozen' => Tab::make('Frozen')
                ->modifyQueryUsing(fn ($query) => $query->where('status', EscrowStatus::Disputed))
                ->badge($count(fn ($q) => $q->where('status', EscrowStatus::Disputed)))
                ->badgeColor('danger'),

            'failed' => Tab::make('Failed or voided')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status',
                    [EscrowStatus::Failed, EscrowStatus::Voided, EscrowStatus::AwaitingPayment])),

            'all' => Tab::make('All'),
        ];
    }
}
