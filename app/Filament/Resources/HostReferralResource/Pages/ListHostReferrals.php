<?php

declare(strict_types=1);

namespace App\Filament\Resources\HostReferralResource\Pages;

use App\Filament\Concerns\DownloadsCsv;
use App\Filament\Resources\HostReferralResource;
use Filament\Resources\Pages\ListRecords;

class ListHostReferrals extends ListRecords
{
    use DownloadsCsv;

    protected static string $resource = HostReferralResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }
}
