<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Enums\EscrowStatus;
use App\Enums\InvoiceType;
use App\Models\EscrowTransaction;
use App\Models\Invoice;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reconciliation and tax, in one place.
 *
 * Reconciliation here means: does what we think we hold match what the state
 * machine says, and is anything stuck? It does not yet call the gateway to
 * compare balances — that needs a settlement report API, and saying so is more
 * useful than a tick that means nothing.
 */
class FinanceDesk extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Finance desk';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'filament.pages.finance-desk';

    public string $period = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public function mount(): void
    {
        $this->period = now()->format('Y-m');
    }

    /** @return array<string, mixed> */
    public function getPosition(): array
    {
        $held = EscrowTransaction::query()
            ->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed])
            ->selectRaw('COUNT(*) n, COALESCE(SUM(gross_amount_minor),0) gross,
                         COALESCE(SUM(host_payout_minor),0) owed_hosts,
                         COALESCE(SUM(guest_service_fee_minor),0) fees,
                         COALESCE(SUM(platform_commission_minor),0) commission')
            ->first();

        return [
            'count' => (int) $held->n,
            'gross' => (int) $held->gross,
            'owed_hosts' => (int) $held->owed_hosts,
            'unearned' => (int) $held->fees + (int) $held->commission,
        ];
    }

    /** @return list<array{label: string, detail: string, ok: bool}> */
    public function getChecks(): array
    {
        $checks = [];

        // Does every held row still add up? The DB constraint should make this
        // impossible, so a hit here means something bypassed it.
        $broken = EscrowTransaction::query()
            // Deposits and GST are part of what the guest paid, so they are part of the sum.
            ->whereRaw('gross_amount_minor <> guest_service_fee_minor + platform_commission_minor + host_payout_minor + deposit_minor + tax_minor')
            ->count();
        $checks[] = [
            'label' => 'Amounts balance',
            'detail' => $broken === 0
                ? 'Every transaction splits exactly into fee, commission, payout, deposit and GST.'
                : $broken.' transactions do not add up. Stop and investigate before any payout.',
            'ok' => $broken === 0,
        ];

        $stuck = EscrowTransaction::query()
            ->where('status', EscrowStatus::PayoutProcessing)
            ->where('updated_at', '<', now()->subHours(6))
            ->count();
        $checks[] = [
            'label' => 'Payouts in flight',
            'detail' => $stuck === 0
                ? 'Nothing has been processing for more than six hours.'
                : $stuck.' payouts have been processing over six hours. The sweep will retry; check the gateway.',
            'ok' => $stuck === 0,
        ];

        $overdue = EscrowTransaction::query()
            ->where('status', EscrowStatus::HeldInEscrow)
            ->where('release_eligible_at', '<=', now()->subHours(2))
            ->count();
        $checks[] = [
            'label' => 'Payouts due',
            'detail' => $overdue === 0
                ? 'Nothing is past its release time.'
                : $overdue.' are past their release time by over two hours. Is the queue worker running?',
            'ok' => $overdue === 0,
        ];

        // Gapless invoice numbering, per series and financial year
        // Each series has a counter; the register is gapless when the number of
        // invoices issued matches the counter it was issued from.
        $gaps = 0;
        foreach (DB::table('invoice_counters')->get() as $counter) {
            $issued = Invoice::query()->where('number', 'like', $counter->series.'%')->count();

            if ($issued !== (int) $counter->last_number) {
                $gaps++;
            }
        }
        $checks[] = [
            'label' => 'Invoice numbering',
            'detail' => $gaps === 0
                ? 'No gaps in any series.'
                : $gaps.' series have a gap. GST registers must be gapless.',
            'ok' => $gaps === 0,
        ];

        $checks[] = [
            'label' => 'Gateway settlement',
            'detail' => 'Not automated. Compare the Razorpay settlement report against the held balance '
                .'by hand until a settlement API is wired in.',
            'ok' => true,
        ];

        return $checks;
    }

    /** @return array<string, mixed> */
    public function getTaxSummary(): array
    {
        [$year, $month] = array_map('intval', explode('-', $this->period ?: now()->format('Y-m')));
        $from = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $to = $from->endOfMonth();

        $invoices = Invoice::query()->whereBetween('issued_at', [$from, $to]);

        // GST is charged on the platform's own fee, not on the room rate, so
        // fee_minor is the taxable value and fee_tax_minor is the tax on it.
        $booking = (clone $invoices)->where('type', InvoiceType::BookingInvoice)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(fee_minor),0) taxable,
                         COALESCE(SUM(fee_tax_minor),0) tax, COALESCE(SUM(total_minor),0) total')
            ->first();

        $credit = (clone $invoices)->where('type', InvoiceType::CreditNote)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(fee_tax_minor),0) tax, COALESCE(SUM(total_minor),0) total')
            ->first();

        $hostGross = (int) EscrowTransaction::query()
            ->where('status', EscrowStatus::ReleasedToHost)
            ->whereBetween('released_at', [$from, $to])
            ->sum('host_payout_minor');

        return [
            'from' => $from,
            'to' => $to,
            'invoice_count' => (int) $booking->n,
            'taxable' => (int) $booking->taxable,
            'gst' => (int) $booking->tax,
            'credit_count' => (int) $credit->n,
            'credit_gst' => (int) $credit->tax,
            'net_gst' => (int) $booking->tax - (int) $credit->tax,
            'host_gross' => $hostGross,
            // Section 194-O: 1% of host gross. Shown as an estimate only.
            'tcs_estimate' => (int) round($hostGross * 0.01),
            'gst_rate' => Settings::get('fee_gst_bps') / 100,
        ];
    }

    /** The month's invoices as CSV, for the accountant. */
    public function exportTax(): StreamedResponse
    {
        [$year, $month] = array_map('intval', explode('-', $this->period ?: now()->format('Y-m')));
        $from = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $to = $from->endOfMonth();

        $filename = 'urbanbnb-tax-'.$from->format('Y-m').'.csv';

        \App\Support\Audit::record('export.csv', label: 'Tax invoices', new: ['month' => $from->format('Y-m')]);

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Number', 'Date', 'Financial year', 'Type', 'Booking', 'Recipient',
                'GSTIN', 'Platform fee', 'GST on fee', 'GST rate %', 'Total', 'Currency']);

            Invoice::query()
                ->whereBetween('created_at', [$from, $to])
                ->with('booking')
                ->orderBy('id')
                ->chunk(500, function ($invoices) use ($out) {
                    foreach ($invoices as $invoice) {
                        $recipient = (array) $invoice->recipient;

                        fputcsv($out, [
                            $invoice->number,
                            $invoice->issued_at->format('Y-m-d'),
                            $invoice->financial_year,
                            $invoice->type->label(),
                            $invoice->booking?->reference,
                            $recipient['name'] ?? '',
                            $recipient['gstin'] ?? '',
                            number_format($invoice->fee_minor / 100, 2, '.', ''),
                            number_format($invoice->fee_tax_minor / 100, 2, '.', ''),
                            number_format($invoice->fee_tax_bps / 100, 2, '.', ''),
                            number_format($invoice->total_minor / 100, 2, '.', ''),
                            $invoice->currency,
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
