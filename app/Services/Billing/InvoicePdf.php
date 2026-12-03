<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;

/** The invoice as a PDF file, for email attachments. */
final class InvoicePdf
{
    /** Null when the PDF library is not installed yet; the email then carries the link only. */
    public static function make(Invoice $invoice): ?string
    {
        if (! class_exists(Dompdf::class)) {
            return null;
        }

        // DejaVu Sans has the rupee sign. Nothing is fetched from the internet.
        $pdf = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]));
        $pdf->loadHtml(view('invoices.pdf', ['invoice' => $invoice->loadMissing('booking.listing')])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public static function filename(Invoice $invoice): string
    {
        return str_replace('/', '-', $invoice->number).'.pdf';
    }
}
