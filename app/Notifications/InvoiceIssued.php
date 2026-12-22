<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\InvoiceType;
use App\Filament\Resources\BookingResource;
use App\Models\Invoice;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Billing\InvoicePdf;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * A document was issued. The person it is addressed to and the team get the
 * PDF. For a guest's invoice the host gets what they will earn instead: the
 * guest's tax invoice is not theirs to have.
 */
final class InvoiceIssued extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    /** @param string $audience recipient|host|admin */
    public function __construct(public readonly Invoice $invoice, public readonly string $audience) {}

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invoice;
        $e = $i->escrowTransaction;
        $alert = $this->toAlert($notifiable);

        $toHost = $this->audience === 'host' || $this->invoice->type === InvoiceType::PayoutStatement;
        $mail = $this->{$toHost ? 'hostMail' : 'mail'}($alert->title)->greeting($alert->title)->line($alert->body)
            ->line('**Booking:** '.$i->booking->reference.' · '.$i->booking->listing->title)
            ->line('**Dates:** '.$this->dates($i->booking));

        if ($this->audience === 'host') {
            return $mail->line('**Commission:** '.$this->inr($e->platform_commission_minor))
                ->line('**You receive:** '.$this->inr($e->payableToHostMinor()))
                ->action('Open bookings', $alert->url);
        }

        if ($this->audience === 'admin') {
            $mail->line('**Document:** '.$i->number.' · '.$i->type->label().' · '.$this->inr($i->total_minor))
                ->line('**Guest paid:** '.$this->inr($e->gross_amount_minor))
                ->line('**Guest service fee:** '.$this->inr($e->guest_service_fee_minor))
                ->line('**Host commission:** '.$this->inr($e->platform_commission_minor))
                ->line('**Host payout:** '.$this->inr($e->payableToHostMinor()));
        }

        if ($pdf = InvoicePdf::make($i)) {
            $mail->attachData($pdf, InvoicePdf::filename($i), ['mime' => 'application/pdf']);
        }

        return $mail->action('View online', URL::temporarySignedRoute('signed.invoice', now()->addDays(30), $i));
    }

    public function toAlert(object $notifiable): Alert
    {
        $i = $this->invoice->loadMissing(['booking.listing', 'escrowTransaction']);
        $amount = $this->inr($i->total_minor);
        $ref = $i->booking->reference;

        [$title, $body] = match (true) {
            $this->audience === 'host' => ['Booking revenue · '.$ref, 'You will receive '.$this->inr($i->escrowTransaction->payableToHostMinor()).' for this stay.'],
            $this->audience === 'admin' => [$i->type->label().' issued · '.$ref, $i->number.' for '.$amount.'.'],
            $i->type === InvoiceType::BookingInvoice => ['Payment receipt and invoice · '.$ref, 'Your invoice '.$i->number.' for '.$amount.' is ready.'],
            $i->type === InvoiceType::CreditNote => ['Credit note · '.$ref, 'Your refund of '.$amount.' is recorded.'],
            default => ['Payout statement · '.$ref, 'Your statement for '.$amount.' is ready.'],
        };

        return new Alert('invoice_issued', $title, $body, url: match ($this->audience) {
            'host' => route('host.requests'),
            'admin' => BookingResource::getUrl('view', ['record' => $i->booking], panel: 'admin'),
            default => route('invoices.show', $i),
        });
    }
}
