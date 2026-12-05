<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayoutResource\Pages;

use App\Filament\Concerns\DownloadsCsv;
use App\Filament\Concerns\UploadsCsv;
use App\Filament\Resources\PayoutResource;
use App\Models\EscrowTransaction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ListPayouts extends ListRecords
{
    use DownloadsCsv, UploadsCsv;

    protected static string $resource = PayoutResource::class;

    public const PAID_COLUMNS = ['booking_reference', 'utr', 'paid_on'];

    protected function csvHoldsMoney(): bool
    {
        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->downloadCsvAction(),
            $this->csvUploadAction(
                name: 'uploadPaidPayouts',
                label: 'Upload paid payouts',
                help: 'For payouts you have already sent from the company bank. One row per booking: the booking '
                    .'reference, the bank UTR, and the date paid (YYYY-MM-DD). Only payouts showing TO_PAY are '
                    .'marked; anything else is skipped. Each host is told, exactly as with "Mark as paid".',
                columns: self::PAID_COLUMNS,
                example: [['UB-EXAMPLE1', 'N123456789012', now()->toDateString()]],
                canUse: fn () => auth()->user()?->canMoveMoney() ?? false,
                saveRow: fn (array $row) => self::markRowPaid($row),
            ),
        ];
    }

    /** @param array<string, string> $row */
    public static function markRowPaid(array $row): void
    {
        Validator::make($row, [
            'booking_reference' => ['required', 'string', 'max:40'],
            'utr' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->validate();

        $escrow = EscrowTransaction::query()
            ->whereHas('booking', fn ($q) => $q->where('reference', $row['booking_reference']))
            ->lockForUpdate()
            ->first();

        $utr = strtoupper($row['utr']);

        if ($escrow === null) {
            throw ValidationException::withMessages(['booking_reference' => "No payment found for {$row['booking_reference']}."]);
        }

        if (! PayoutResource::isToPay($escrow)) {
            throw ValidationException::withMessages(['booking_reference' => "{$row['booking_reference']} is "
                .PayoutResource::holdStatus($escrow).', not TO_PAY. Nothing changed.']);
        }

        if (EscrowTransaction::query()->where('payout_utr', $utr)->exists()) {
            throw ValidationException::withMessages(['utr' => "UTR {$utr} is already recorded on another payout."]);
        }

        PayoutResource::markPaid($escrow, $utr, $row['paid_on']);
    }
}
