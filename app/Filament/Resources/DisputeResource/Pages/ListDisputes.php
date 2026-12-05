<?php

namespace App\Filament\Resources\DisputeResource\Pages;

use App\Enums\DisputeStatus;
use App\Filament\Resources\DisputeResource;
use App\Models\Dispute;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListDisputes extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = DisputeResource::class;

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Needs a decision')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status', [DisputeStatus::Open, DisputeStatus::UnderReview]))
                ->badge(Dispute::query()->whereIn('status', [DisputeStatus::Open, DisputeStatus::UnderReview])->count()),
            'closed' => Tab::make('Closed')
                ->modifyQueryUsing(fn ($query) => $query->whereNotIn('status', [DisputeStatus::Open, DisputeStatus::UnderReview])),
            'all' => Tab::make('All'),
        ];
    }
}
