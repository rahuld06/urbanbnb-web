<?php

namespace App\Filament\Resources\SupportTicketResource\Pages;

use App\Enums\TicketStatus;
use App\Filament\Resources\SupportTicketResource;
use App\Models\SupportTicket;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListTickets extends ListRecords
{
    protected static string $resource = SupportTicketResource::class;

    public function getTabs(): array
    {
        $waiting = SupportTicket::query()->where('awaiting_staff', true)
            ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])->count();

        return [
            'waiting' => Tab::make('Waiting on us')
                ->modifyQueryUsing(fn ($query) => $query->where('awaiting_staff', true)
                    ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed]))
                ->badge($waiting)
                ->badgeColor('warning'),

            'urgent' => Tab::make('Urgent')
                ->modifyQueryUsing(fn ($query) => $query->where('priority', 'urgent')
                    ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed]))
                ->badge(SupportTicket::query()->where('priority', 'urgent')
                    ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])->count())
                ->badgeColor('danger'),

            'mine' => Tab::make('Assigned to me')
                ->modifyQueryUsing(fn ($query) => $query->where('assigned_to', auth()->id())
                    ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])),

            'open' => Tab::make('All open')
                ->modifyQueryUsing(fn ($query) => $query
                    ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])),

            'all' => Tab::make('All'),
        ];
    }
}
