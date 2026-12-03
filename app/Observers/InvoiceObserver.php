<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Notifications\InvoiceIssued;
use App\Services\Notify\AdminNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Invoices can never be edited once issued, so only "created" matters. */
final class InvoiceObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Invoice $invoice): void
    {
        AdminNotifier::safely(function () use ($invoice) {
            $invoice->loadMissing(['user', 'booking.host', 'escrowTransaction']);
            $invoice->user?->notify(new InvoiceIssued($invoice, 'recipient'));
            if ($invoice->type === InvoiceType::BookingInvoice) {
                $invoice->booking?->host?->notify(new InvoiceIssued($invoice, 'host'));
            }
            AdminNotifier::send(new InvoiceIssued($invoice, 'admin'));
        });
    }
}
