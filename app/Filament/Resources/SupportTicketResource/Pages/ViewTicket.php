<?php

namespace App\Filament\Resources\SupportTicketResource\Pages;

use App\Filament\Resources\SupportTicketResource;
use Filament\Resources\Pages\Page;

class ViewTicket extends Page
{
    protected static string $resource = SupportTicketResource::class;

    protected static string $view = 'filament.pages.ticket';

    public $record;

    public function mount($record): void
    {
        $this->record = \App\Models\SupportTicket::query()
            ->with(['messages.sender', 'messages.attachments', 'user', 'booking.listing', 'assignee'])
            ->findOrFail($record);
    }

    public function getTitle(): string
    {
        return $this->record->reference.' — '.$this->record->subject;
    }
}
