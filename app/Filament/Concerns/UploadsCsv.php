<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Audit;
use App\Support\Csv;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Upload CSV" with a template. Rows are checked one at a time: a good row is
 * saved, a bad row is skipped and reported with its line number, so one typo
 * never blocks the rest of the file.
 */
trait UploadsCsv
{
    /**
     * @param  list<string>  $columns  the header the file must have
     * @param  list<list<string>>  $example  rows for the template
     * @param  Closure(array<string, string>): void  $saveRow  throws ValidationException to skip a row
     */
    protected function csvUploadAction(string $name, string $label, string $help, array $columns, array $example,
        Closure $canUse, Closure $saveRow): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible($canUse)
            ->modalDescription($help)
            ->modalSubmitActionLabel('Upload')
            ->extraModalFooterActions([
                Action::make($name.'Template')
                    ->label('Download template')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(fn () => Csv::download(str($name)->kebab().'-template.csv', $columns, $example)),
            ])
            ->form([
                FileUpload::make('file')
                    ->label('CSV file')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($label, $columns, $canUse, $saveRow) {
                abort_unless($canUse(), 403);

                $read = Csv::read($data['file']->getRealPath(), $columns);

                if ($read['error'] !== null) {
                    Notification::make()->title('File not accepted')->body($read['error'])->danger()->persistent()->send();

                    return;
                }

                $saved = 0;
                $skipped = [];

                foreach ($read['rows'] as $line => $row) {
                    try {
                        DB::transaction(fn () => $saveRow($row));
                        $saved++;
                    } catch (ValidationException $e) {
                        $skipped[] = "Line {$line}: ".collect($e->errors())->flatten()->implode(' ');
                    } catch (Throwable $e) {
                        report($e);
                        $skipped[] = "Line {$line}: ".$e->getMessage();
                    }
                }

                Audit::record('import.csv', label: $label, new: ['saved' => $saved, 'skipped' => count($skipped)]);

                Notification::make()
                    ->title("{$saved} saved, ".count($skipped).' skipped')
                    ->body($skipped ? implode('<br>', array_map(e(...), array_slice($skipped, 0, 15)))
                        .(count($skipped) > 15 ? '<br>…and '.(count($skipped) - 15).' more' : '') : null)
                    ->{$skipped ? 'warning' : 'success'}()
                    ->persistent()
                    ->send();
            });
    }
}
