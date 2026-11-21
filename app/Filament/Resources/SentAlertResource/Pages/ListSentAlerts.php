<?php

declare(strict_types=1);

namespace App\Filament\Resources\SentAlertResource\Pages;

use App\Filament\Resources\SentAlertResource;
use Filament\Resources\Pages\ListRecords;

class ListSentAlerts extends ListRecords
{
    protected static string $resource = SentAlertResource::class;
}
