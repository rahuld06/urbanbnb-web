<?php

declare(strict_types=1);

namespace App\Filament\Resources\WebhookEventResource\Pages;

use App\Filament\Resources\WebhookEventResource;
use Filament\Resources\Pages\ListRecords;

class ListWebhookEvents extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = WebhookEventResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }
}
