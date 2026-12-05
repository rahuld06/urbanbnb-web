<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListInvoices extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = InvoiceResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }
}
