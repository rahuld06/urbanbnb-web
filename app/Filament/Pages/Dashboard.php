<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;

/** Filament's own dashboard, filed under its sidebar group. Same URL and route name. */
class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $navigationGroup = AdminNavigation::DASHBOARD;

    protected static ?string $navigationLabel = 'Command Center';
}
