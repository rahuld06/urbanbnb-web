<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Filament\Widgets\BookingVolumeChart;
use App\Filament\Widgets\FinancialPosition;
use App\Filament\Widgets\MarketplaceKpis;
use App\Filament\Widgets\OperationsQueue;
use App\Filament\Widgets\ReviewHealth;
use App\Filament\Widgets\RiskSignals;
use App\Support\Audit;
use App\Support\Csv;
use Filament\Actions\Action;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Filament's own dashboard, filed under its sidebar group. Same URL and route name. */
class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $navigationGroup = AdminNavigation::DASHBOARD;

    protected static ?string $navigationLabel = 'Command Center';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadCsv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn () => Csv::canDownload(false))
                ->action(fn () => $this->downloadCsv()),
        ];
    }

    /** The dashboard's figures as rows. The money panel only for super admins. */
    public function downloadCsv(): StreamedResponse
    {
        abort_unless(Csv::canDownload(false), 403);

        $widgets = [MarketplaceKpis::class, OperationsQueue::class, ReviewHealth::class, RiskSignals::class];
        if (Csv::canDownload(true)) {
            $widgets[] = FinancialPosition::class;
        }

        $rows = [];
        foreach ($widgets as $class) {
            try {
                $widget = app($class);
                foreach (invade($widget)->getStats() as $stat) {
                    /** @var Stat $stat */
                    $rows[] = [$widget->getHeading() ?? class_basename($class), $stat->getLabel(), $stat->getValue(), $stat->getDescription()];
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        try {
            $chart = invade(app(BookingVolumeChart::class))->getData();
            foreach ($chart['datasets'] ?? [] as $set) {
                foreach ($chart['labels'] ?? [] as $i => $label) {
                    $rows[] = ['Booking volume', $set['label'] ?? 'Bookings', $set['data'][$i] ?? '', $label];
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        Audit::record('export.csv', label: 'Dashboard', new: ['rows' => count($rows)]);

        return Csv::download('dashboard-'.now()->format('Y-m-d-His').'.csv',
            ['section', 'metric', 'value', 'note'], $rows);
    }
}
