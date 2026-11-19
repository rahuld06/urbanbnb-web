<?php

namespace App\Filament\Resources\ReviewResource\Pages;

use App\Filament\Resources\ReviewResource;
use App\Models\Review;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'low' => Tab::make('One and two stars')
                ->modifyQueryUsing(fn ($query) => $query->where('rating', '<=', 2))
                ->badge(Review::query()->where('rating', '<=', 2)->where('is_published', true)->count())
                ->badgeColor('danger'),
            'hidden' => Tab::make('Hidden')
                ->modifyQueryUsing(fn ($query) => $query->where('is_published', false)),
        ];
    }
}
