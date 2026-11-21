<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuestReviewResource\Pages;

use App\Filament\Resources\GuestReviewResource;
use App\Models\GuestReview;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListGuestReviews extends ListRecords
{
    protected static string $resource = GuestReviewResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'low' => Tab::make('One and two stars')
                ->modifyQueryUsing(fn ($query) => $query->where('rating', '<=', 2))
                ->badge(GuestReview::query()->where('rating', '<=', 2)->where('is_published', true)->count())
                ->badgeColor('danger'),
            'private' => Tab::make('With a private note')
                ->modifyQueryUsing(fn ($query) => $query->whereNotNull('private_feedback')->where('private_feedback', '!=', '')),
            'hidden' => Tab::make('Hidden')
                ->modifyQueryUsing(fn ($query) => $query->where('is_published', false)),
        ];
    }
}
