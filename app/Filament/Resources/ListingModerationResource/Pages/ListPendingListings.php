<?php

namespace App\Filament\Resources\ListingModerationResource\Pages;

use App\Enums\ListingStatus;
use App\Filament\Resources\ListingModerationResource;
use App\Models\Listing;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListPendingListings extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = ListingModerationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->downloadCsvAction(),
            \Filament\Actions\Action::make('bulkImport')
                ->label('Upload CSV (bulk import)')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn () => \App\Filament\Pages\BulkListingImport::canAccess())
                ->url(fn () => \App\Filament\Pages\BulkListingImport::getUrl()),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (ListingStatus $status) => Listing::query()->where('status', $status)->count();

        return [
            'waiting' => Tab::make('Waiting for review')
                ->modifyQueryUsing(fn ($query) => $query->where('status', ListingStatus::PendingApproval))
                ->badge($count(ListingStatus::PendingApproval))
                ->badgeColor('warning'),

            'live' => Tab::make('Live')
                ->modifyQueryUsing(fn ($query) => $query->where('status', ListingStatus::Approved))
                ->badge($count(ListingStatus::Approved))
                ->badgeColor('success'),

            'sent_back' => Tab::make('Sent back')
                ->modifyQueryUsing(fn ($query) => $query->where('status', ListingStatus::Rejected))
                ->badge($count(ListingStatus::Rejected)),

            'drafts' => Tab::make('Drafts')
                ->modifyQueryUsing(fn ($query) => $query->where('status', ListingStatus::Draft))
                ->badge($count(ListingStatus::Draft)),

            'all' => Tab::make('All'),
        ];
    }
}
