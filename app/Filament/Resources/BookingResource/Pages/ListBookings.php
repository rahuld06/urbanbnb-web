<?php

namespace App\Filament\Resources\BookingResource\Pages;

use App\Enums\BookingStatus;
use App\Filament\Resources\BookingResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListBookings extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = BookingResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'requests' => Tab::make('Waiting for host')
                ->modifyQueryUsing(fn ($query) => $query->where('status', BookingStatus::Requested)),
            'upcoming' => Tab::make('Upcoming')
                ->modifyQueryUsing(fn ($query) => $query->where('status', BookingStatus::Confirmed)),
            'ongoing' => Tab::make('Ongoing')
                ->modifyQueryUsing(fn ($query) => $query->where('status', BookingStatus::CheckedIn)->whereNull('checked_out_at')),
            // Checked out by the host, or completed after the payout.
            'completed' => Tab::make('Completed')
                ->modifyQueryUsing(fn ($query) => $query->where(fn ($q) => $q->where('status', BookingStatus::Completed)
                    ->orWhere(fn ($q) => $q->where('status', BookingStatus::CheckedIn)->whereNotNull('checked_out_at')))),
            'cancelled' => Tab::make('Cancelled')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status',
                    [BookingStatus::Cancelled, BookingStatus::Declined, BookingStatus::Expired])),
            'door_checks' => Tab::make('Check-in / check-out log')
                ->modifyQueryUsing(fn ($query) => $query->whereHas('inspections')),
        ];
    }
}
