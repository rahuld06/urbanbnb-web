<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use DateTimeInterface;
use Filament\Support\Contracts\HasLabel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV in and out of the admin panel.
 *
 * Who may download: support agents never; auditors and super admins may take
 * operational lists; only super admins may take lists that show money owed or
 * paid. Every download is written to the audit log by the caller.
 */
final class Csv
{
    /** A download stops here; past this, filter the list first. */
    public const MAX_ROWS = 20_000;

    public static function canDownload(bool $money): bool
    {
        $user = auth()->user();

        if (! $user?->isAdmin()) {
            return false;
        }

        return $money ? $user->canMoveMoney() : $user->canModerate();
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and accents as UTF-8
            fputcsv($out, array_map(self::safe(...), $header));
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A value as plain text, for one cell. */
    public static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'yes' : 'no',
            $value instanceof HasLabel => (string) $value->getLabel(),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_array($value) => implode(', ', array_map(self::text(...), $value)),
            is_scalar($value) || $value instanceof \Stringable => trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES)),
            default => '',
        };
    }

    /**
     * Stops a cell being read as a formula by Excel or Sheets. Negative
     * amounts ("-15", "-₹1,200.00") are left as they are.
     */
    public static function safe(mixed $value): string
    {
        $value = self::text($value);

        if ($value !== '' && preg_match('/^[=+\-@\t\r]/u', $value) && ! preg_match('/^-[\d.,₹%\s]+$/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Reads an uploaded CSV whose header must be exactly $columns.
     *
     * @param  list<string>  $columns
     * @return array{rows: array<int, array<string, string>>, error: ?string} rows keyed by file line number
     */
    public static function read(string $path, array $columns, int $maxRows = 2000): array
    {
        $handle = fopen($path, 'rb');
        $header = $handle ? fgetcsv($handle) : false;

        if ($header === false) {
            $handle && fclose($handle);

            return ['rows' => [], 'error' => 'The file is empty.'];
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

        if (array_map(fn ($h) => strtolower(trim((string) $h)), $header) !== $columns) {
            fclose($handle);

            return ['rows' => [], 'error' => 'The header row does not match the template. Download the template and keep its columns unchanged.'];
        }

        $rows = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if (count($rows) >= $maxRows) {
                fclose($handle);

                return ['rows' => [], 'error' => "More than {$maxRows} rows. Split the file and upload each part."];
            }

            $values = array_pad(array_slice($row, 0, count($columns)), count($columns), '');
            $rows[$line] = array_combine($columns, array_map(fn ($v) => trim((string) $v), $values));
        }

        fclose($handle);

        return ['rows' => $rows, 'error' => null];
    }
}
