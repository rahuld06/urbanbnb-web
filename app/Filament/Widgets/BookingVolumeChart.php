<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Daily booking value over the last 30 days. */
class BookingVolumeChart extends ChartWidget
{
    protected static ?string $heading = 'Booking value, last 30 days';

    protected static ?int $sort = 5;

    protected static ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $rows = Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed])
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('DATE(created_at) AS day, SUM(total_price_minor) AS total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $values = [];

        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $labels[] = Carbon::parse($day)->format('j M');
            $values[] = round(((int) ($rows[$day] ?? 0)) / 100, 2);
        }

        return [
            'datasets' => [[
                'label' => 'Booking value (₹)',
                'data' => $values,
                'borderColor' => '#16C047',
                'backgroundColor' => 'rgba(22, 192, 71, 0.12)',
                'fill' => true,
                'tension' => 0.3,
            ]],
            'labels' => $labels,
        ];
    }
}
