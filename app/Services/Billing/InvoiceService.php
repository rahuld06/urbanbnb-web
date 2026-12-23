<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceType;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Company;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Issues the three documents this marketplace owes people:
 *
 *   Tax invoice      guest, when the booking is confirmed and money is captured
 *   Credit note      guest, when money goes back (cancellation or dispute)
 *   Payout statement host, when a payout is sent, showing the commission deducted
 *
 * Numbers are gapless per series and financial year, issued under a row lock.
 * Documents are immutable: a mistake is corrected with a credit note.
 *
 * GST here is charged on the PLATFORM'S OWN FEES only. Whether the stay itself
 * attracts GST, and whether you must collect TCS under section 194-O, depends on
 * your registration and turnover. Have a chartered accountant confirm both
 * before these go to real customers.
 */
final class InvoiceService
{
    public function bookingInvoice(Booking $booking): ?Invoice
    {
        $escrow = $booking->escrowTransaction;

        if ($escrow === null || $this->exists($booking, InvoiceType::BookingInvoice)) {
            return null;
        }

        // GST on top (charged separately) or, for bookings made without it, inside the fee.
        $gstOnTop = $booking->fee_gst_minor > 0 || $booking->room_gst_minor > 0;
        $feeTax = $gstOnTop ? $booking->fee_gst_minor : $this->taxOn($booking->guest_service_fee_minor);
        $feeGstPercent = rtrim(rtrim(number_format(Settings::get('fee_gst_bps') / 100, 2), '0'), '.');
        // fee_gst_minor already includes the commission GST when the guest pays it; show it on its own line.
        $commissionGst = $escrow->commission_gst_payer === 'guest' ? (int) $booking->commission_gst_minor : 0;
        $hostCollectsRoomGst = $escrow->room_gst_to_host_minor > 0;
        $releaseNote = Settings::text('release_after') === 'check_in'
            ? 'Released to the host 24 hours after verified check-in.'
            : 'Released to the host 24 hours after check-out.';

        return $this->issue(
            type: InvoiceType::BookingInvoice,
            recipient: $booking->customer,
            booking: $booking,
            escrow: $escrow,
            subtotal: $booking->subtotal_minor + $booking->extra_guest_fee_minor + $booking->cleaning_fee_minor,
            fee: $booking->guest_service_fee_minor,
            feeTax: $feeTax,
            total: $booking->total_price_minor,
            lines: [
                $this->line(
                    "{$booking->listing->title} — {$booking->nights} nights"
                        ." ({$booking->check_in_date->format('j M Y')} to {$booking->check_out_date->format('j M Y')})",
                    $booking->nights,
                    $booking->nightly_rate_minor,
                    $booking->subtotal_minor,
                ),
                ...($booking->extra_guest_fee_minor > 0 ? [$this->line('Extra guest charge', 1,
                    $booking->extra_guest_fee_minor, $booking->extra_guest_fee_minor)] : []),
                $this->line('Cleaning fee', 1, $booking->cleaning_fee_minor, $booking->cleaning_fee_minor),
                $this->line($gstOnTop ? 'Marketplace and escrow fee' : 'Marketplace and escrow fee (inclusive of GST where applicable)', 1,
                    $booking->guest_service_fee_minor, $booking->guest_service_fee_minor),
                ...($booking->fee_gst_minor - $commissionGst > 0 ? [$this->line("GST on marketplace fee ({$feeGstPercent}%)", 1,
                    $booking->fee_gst_minor - $commissionGst, $booking->fee_gst_minor - $commissionGst)] : []),
                ...($commissionGst > 0 ? [$this->line("GST on host commission ({$feeGstPercent}%)", 1,
                    $commissionGst, $commissionGst)] : []),
                ...($booking->room_gst_minor > 0 ? [$this->line(
                    'GST on accommodation ('.rtrim(rtrim(number_format($booking->room_gst_bps / 100, 2), '0'), '.').'%), '
                        .($hostCollectsRoomGst
                            ? 'charged by the GST-registered host'.($booking->host?->hostProfile?->gstin ? ' (GSTIN '.$booking->host->hostProfile->gstin.')' : '')
                                .' and collected on their behalf; TCS deducted under section 52, CGST Act'
                            : 'collected by UrbanBnB as e-commerce operator under section 9(5), CGST Act'), 1,
                    $booking->room_gst_minor, $booking->room_gst_minor)] : []),
                ...($booking->security_deposit_minor > 0 ? [$this->line(
                    'Refundable security deposit (held, not a charge; returned after check-out unless a claim is upheld)',
                    1, $booking->security_deposit_minor, $booking->security_deposit_minor)] : []),
            ],
            notes: 'Paid in advance and held in escrow. '.$releaseNote,
        );
    }

    public function creditNote(Booking $booking, int $refundedMinor, string $reason): ?Invoice
    {
        $escrow = $booking->escrowTransaction;

        if ($escrow === null || $refundedMinor < 1) {
            return null;
        }

        return $this->issue(
            type: InvoiceType::CreditNote,
            recipient: $booking->customer,
            booking: $booking,
            escrow: $escrow,
            subtotal: $refundedMinor,
            fee: 0,
            feeTax: 0,
            total: $refundedMinor,
            lines: [
                $this->line("Refund against booking {$booking->reference}", 1, $refundedMinor, $refundedMinor),
            ],
            notes: $reason,
        );
    }

    public function payoutStatement(EscrowTransaction $escrow): ?Invoice
    {
        $booking = $escrow->booking;

        if ($this->exists($booking, InvoiceType::PayoutStatement)) {
            return null;
        }

        $commission = $escrow->platform_commission_minor;
        $commissionTax = $this->taxOn($commission);
        $paid = $escrow->payableToHostMinor();

        $lines = [
            $this->line("Stay {$booking->reference} — {$booking->listing->title}", 1,
                $escrow->host_payout_minor + $commission, $escrow->host_payout_minor + $commission),
            $this->line('Less: platform commission ('.($escrow->commission_rate_bps / 100).'%, inclusive of GST)', 1, -$commission, -$commission),
        ];

        if ($escrow->settlement_host_payout_minor !== null) {
            $lines[] = $this->line('Less: dispute settlement adjustment', 1,
                $escrow->settlement_host_payout_minor - $escrow->host_payout_minor,
                $escrow->settlement_host_payout_minor - $escrow->host_payout_minor);
        }

        return $this->issue(
            type: InvoiceType::PayoutStatement,
            recipient: $escrow->host,
            booking: $booking,
            escrow: $escrow,
            subtotal: $escrow->host_payout_minor + $commission,
            fee: $commission,
            feeTax: $commissionTax,
            total: $paid,
            lines: $lines,
            notes: trim('Paid to '.($escrow->payout_destination_label ?? 'your registered account')
                .($escrow->payout_utr ? ' · bank reference '.$escrow->payout_utr : '')),
        );
    }

    // ── internals ────────────────────────────────────────────────────────────

    private function issue(
        InvoiceType $type,
        User $recipient,
        Booking $booking,
        EscrowTransaction $escrow,
        int $subtotal,
        int $fee,
        int $feeTax,
        int $total,
        array $lines,
        ?string $notes = null,
    ): Invoice {
        return DB::transaction(function () use ($type, $recipient, $booking, $escrow, $subtotal, $fee, $feeTax, $total, $lines, $notes) {
            $year = $this->financialYear();

            return Invoice::query()->create([
                'number' => $this->nextNumber($type, $year),
                'type' => $type,
                'financial_year' => $year,
                'user_id' => $recipient->id,
                'booking_id' => $booking->id,
                'escrow_transaction_id' => $escrow->id,
                'currency' => $escrow->currency,
                'subtotal_minor' => max($subtotal, 0),
                'fee_minor' => max($fee, 0),
                'fee_tax_minor' => max($feeTax, 0),
                'total_minor' => max($total, 0),
                'fee_tax_bps' => Settings::get('fee_gst_bps'),
                'issuer' => $type === InvoiceType::PayoutStatement
                    ? ['support_email' => Company::hostEmail()] + Company::issuer() : Company::issuer(),
                'recipient' => array_filter([
                    'name' => $recipient->name,
                    'email' => $recipient->email,
                    'gstin' => $recipient->hostProfile?->gstin,
                    'city' => $booking->listing->city,
                ]),
                'lines' => $lines,
                'notes' => $notes ? mb_substr($notes, 0, 450) : null,
                'issued_at' => now(),
            ]);
        });
    }

    /** Gapless per series: take the lock, increment, release. */
    private function nextNumber(InvoiceType $type, string $year): string
    {
        $series = $type->prefix().'/'.$year;

        $next = DB::transaction(function () use ($series) {
            $row = DB::table('invoice_counters')->where('series', $series)->lockForUpdate()->first();

            if ($row === null) {
                DB::table('invoice_counters')->insert([
                    'series' => $series, 'last_number' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return 1;
            }

            DB::table('invoice_counters')->where('series', $series)
                ->update(['last_number' => $row->last_number + 1, 'updated_at' => now()]);

            return $row->last_number + 1;
        });

        return $series.'/'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /** Indian financial year: April to March. */
    private function financialYear(): string
    {
        $now = now();
        $start = $now->month >= 4 ? $now->year : $now->year - 1;

        return $start.'-'.substr((string) ($start + 1), 2);
    }

    /**
     * GST contained in a GST-inclusive amount: amount × rate / (100% + rate).
     * (18% inside ₹50 is ₹7.63, not ₹9.) Used for the commission and for
     * guest fees on bookings made without GST on top.
     */
    private function taxOn(int $amountMinor): int
    {
        $bps = Settings::get('fee_gst_bps');
        $divisor = 10_000 + $bps;

        return intdiv($amountMinor * $bps + intdiv($divisor, 2), $divisor);
    }

    private function line(string $description, int $qty, int $unitMinor, int $amountMinor): array
    {
        return ['description' => $description, 'qty' => $qty, 'unit_minor' => $unitMinor, 'amount_minor' => $amountMinor];
    }

    private function exists(Booking $booking, InvoiceType $type): bool
    {
        return Invoice::query()->where('booking_id', $booking->id)->where('type', $type)->exists();
    }
}
