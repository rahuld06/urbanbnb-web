<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Audit;
use App\Support\Csv;
use Filament\Actions\Action;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * "Download CSV" on a resource list. The file holds what the list shows:
 * the same columns, the open tab, the filters and the search.
 */
trait DownloadsCsv
{
    /** Lists showing money owed or paid are for super admins only. */
    protected function csvHoldsMoney(): bool
    {
        return false;
    }

    protected function getHeaderActions(): array
    {
        return [$this->downloadCsvAction()];
    }

    protected function downloadCsvAction(): Action
    {
        return Action::make('downloadCsv')
            ->label('Download CSV')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn () => Csv::canDownload($this->csvHoldsMoney()))
            ->action(fn () => $this->downloadCsv());
    }

    public function downloadCsv(): StreamedResponse
    {
        abort_unless(Csv::canDownload($this->csvHoldsMoney()), 403);

        $columns = collect($this->getTable()->getColumns())
            ->reject(fn (Column $column) => $column->isHidden())
            ->values();

        $records = $this->getFilteredSortedTableQuery()->limit(Csv::MAX_ROWS)->get();

        $rows = $records->map(fn (Model $record) => $columns
            ->map(fn (Column $column) => self::csvCell($column, $record))
            ->all())->all();

        $screen = (string) static::getResource()::getPluralModelLabel();

        Audit::record('export.csv', label: $screen, new: array_filter([
            'rows' => count($rows),
            'tab' => property_exists($this, 'activeTab') ? $this->activeTab : null,
            'search' => $this->tableSearch ?: null,
            'filters' => collect($this->tableFilters ?? [])
                ->map(fn ($f) => is_array($f) ? array_filter($f, fn ($v) => filled($v)) : $f)
                ->filter(fn ($f) => filled($f))->all() ?: null,
        ], fn ($v) => $v !== null));

        return Csv::download(
            str($screen)->slug().'-'.now()->format('Y-m-d-His').'.csv',
            $columns->map(fn (Column $column) => Csv::text($column->getLabel()))->all(),
            $rows,
        );
    }

    /** A cell as the list shows it, without the HTML. */
    private static function csvCell(Column $column, Model $record): string
    {
        $column->record($record);

        try {
            $state = $column->getState();
        } catch (Throwable) {
            return '';
        }

        if (blank($state)) {
            return '';
        }

        $values = is_iterable($state) && ! is_string($state) ? collect($state)->all() : [$state];

        return collect($values)->map(function ($value) use ($column) {
            if (is_bool($value) || ! method_exists($column, 'formatState')) {
                return Csv::text($value);
            }

            try {
                return Csv::text($column->formatState($value));
            } catch (Throwable) {
                return Csv::text($value);
            }
        })->implode(', ');
    }
}
