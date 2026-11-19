<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceType: string
{
    /** Issued to the guest when a booking is confirmed and money is captured. */
    case BookingInvoice = 'booking_invoice';

    /** Issued to the guest when money goes back, in full or in part. */
    case CreditNote = 'credit_note';

    /** Issued to the host when a payout is sent, showing the commission deducted. */
    case PayoutStatement = 'payout_statement';

    public function label(): string
    {
        return match ($this) {
            self::BookingInvoice => 'Tax invoice',
            self::CreditNote => 'Credit note',
            self::PayoutStatement => 'Payout statement',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::BookingInvoice => config('company.invoice.booking_prefix'),
            self::CreditNote => config('company.invoice.credit_prefix'),
            self::PayoutStatement => config('company.invoice.payout_prefix'),
        };
    }
}
