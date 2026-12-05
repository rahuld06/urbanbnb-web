<?php

namespace App\Filament\Resources\HostProfileResource\Pages;

use App\Filament\Resources\HostProfileResource;
use Filament\Resources\Pages\ListRecords;

class ListHostProfiles extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = HostProfileResource::class;
}
