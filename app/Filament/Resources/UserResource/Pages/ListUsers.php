<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = UserResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Everyone'),
            'guests' => Tab::make('Guests')->modifyQueryUsing(fn ($query) => $query->where('role', UserRole::Customer)),
            'hosts' => Tab::make('Hosts')->modifyQueryUsing(fn ($query) => $query->where('role', UserRole::Host)),
            'admins' => Tab::make('Admins')->modifyQueryUsing(fn ($query) => $query->where('role', UserRole::Admin)),
            'suspended' => Tab::make('Suspended')
                ->modifyQueryUsing(fn ($query) => $query->whereNotNull('suspended_at'))
                ->badge(User::query()->whereNotNull('suspended_at')->count()),
        ];
    }
}
