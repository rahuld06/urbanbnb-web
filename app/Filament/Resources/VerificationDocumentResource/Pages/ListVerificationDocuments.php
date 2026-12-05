<?php

namespace App\Filament\Resources\VerificationDocumentResource\Pages;

use App\Enums\VerificationStatus;
use App\Filament\Resources\VerificationDocumentResource;
use App\Models\VerificationDocument;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListVerificationDocuments extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = VerificationDocumentResource::class;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Waiting')
                ->modifyQueryUsing(fn ($query) => $query->where('status', VerificationStatus::Pending))
                ->badge(VerificationDocument::query()->pending()->count()),
            'approved' => Tab::make('Verified')
                ->modifyQueryUsing(fn ($query) => $query->where('status', VerificationStatus::Approved)),
            'rejected' => Tab::make('Rejected')
                ->modifyQueryUsing(fn ($query) => $query->where('status', VerificationStatus::Rejected)),
            'all' => Tab::make('All'),
        ];
    }
}
