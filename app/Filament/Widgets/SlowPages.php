<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Support\PageSpeed;
use Filament\Widgets\Widget;

/** The slowest pages of the last 7 days, by the time 95 of every 100 visits stay within. */
class SlowPages extends Widget
{
    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = 'full';

    protected static string $view = 'filament.widgets.slow-pages';

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['pages' => PageSpeed::slowest()];
    }
}
