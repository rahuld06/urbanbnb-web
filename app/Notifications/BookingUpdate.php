<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\BuildsUrbanMail;
use App\Notifications\Concerns\UsesChannels;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * One booking event, told to one side (guest, host or admin) by email, WhatsApp,
 * push and the notifications list. WhatsApp uses the single "booking_update"
 * template: Hi {{1}}, update on UrbanBNB booking {{2}} ({{3}}, {{4}}): {{5}}
 */
final class BookingUpdate extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    /** @param array<string, mixed> $extra e.g. ['problems' => [...], 'amount_minor' => 123] */
    public function __construct(
        public readonly Booking $booking,
        public readonly string $event,
        public readonly string $audience,   // guest | host | admin
        public readonly array $extra = [],
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push', 'whatsapp']);
    }

    /** The one-sentence update, used everywhere. */
    public function headline(): string
    {
        $b = $this->booking;
        $guest = $b->customer?->name ?? 'The guest';
        $problems = $this->extra['problems'] ?? [];
        $issue = $problems ? ' Reported: '.implode('; ', $problems).'.' : ' Everything was in order.';

        return match ([$this->event, $this->audience]) {
            ['payment_received', 'guest'] => 'Payment of '.$this->inr($b->total_price_minor).' received. The host has '.\App\Support\Settings::get('host_response_window_hours').' hours to accept; if not, you get it all back.',
            ['payment_received', 'admin'] => "{$guest} paid ".$this->inr($b->total_price_minor).'. Waiting for the host to accept.',
            ['confirmed', 'host'] => "You accepted {$guest}. The guest has the address. Show your check-in QR when they arrive.",
            ['confirmed', 'admin'] => 'Host accepted. Payment captured and held.',
            ['declined', 'admin'] => 'Host declined or did not answer. The guest is refunded in full.',
            ['cancelled', 'host'] => "{$guest} cancelled. The dates are free again.",
            ['cancelled', 'admin'] => "{$guest} cancelled.".(isset($this->extra['amount_minor']) ? ' Refund: '.$this->inr((int) $this->extra['amount_minor']).'.' : ''),
            ['checked_in', 'guest'] => 'You are checked in. Enjoy your stay!'.($problems ? ' We told the host about: '.implode('; ', $problems).'.' : ''),
            ['checked_in', 'host'] => "{$guest} checked in by scanning your QR.".$issue,
            ['checked_in', 'admin'] => "{$guest} checked in.".$issue,
            ['checked_out', 'guest'] => 'The host confirmed your check-out. Thank you for staying!'.($problems ? ' The host noted: '.implode('; ', $problems).'.' : ''),
            ['checked_out', 'host'] => 'Check-out recorded.'.$issue,
            ['checked_out', 'admin'] => 'Host recorded the check-out.'.$issue,
            ['payout_sent', 'admin'] => 'Host payout sent: '.$this->inr((int) ($this->extra['amount_minor'] ?? 0)).'.',
            ['refunded', 'admin'] => 'Refund issued: '.$this->inr((int) ($this->extra['amount_minor'] ?? 0)).'.',
            default => 'Booking updated.',
        };
    }

    private function title(): string
    {
        return match ($this->event) {
            'payment_received' => 'Payment received',
            'confirmed' => 'Booking confirmed',
            'declined' => 'Booking declined',
            'cancelled' => 'Booking cancelled',
            'checked_in' => 'Checked in',
            'checked_out' => 'Checked out',
            'payout_sent' => 'Payout sent',
            'refunded' => 'Refund issued',
            default => 'Booking update',
        };
    }

    private function link(): string
    {
        return match ($this->audience) {
            'host' => route('host.requests'),
            'admin' => \App\Filament\Resources\BookingResource::getUrl('view', ['record' => $this->booking]),
            default => route('trips'),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking->loadMissing(['listing', 'customer', 'host', 'invoices', 'escrowTransaction']);
        $mail = $this->{$this->audience === 'host' ? 'hostMail' : 'mail'}($this->title().': '.$b->listing->title.' ('.$b->reference.')')
            ->greeting($this->title())
            ->line($this->headline())
            ->line('**Booking:** '.$b->reference)
            ->line('**Stay:** '.$b->listing->title.', '.$b->listing->city)
            ->line('**Dates:** '.$this->dates($b).' · '.$b->nights.' night(s) · '.$b->guests_count.' guest(s)')
            ->line('**Amount:** '.$this->inr($b->total_price_minor).' · '.$b->paymentStatusLabel());

        if ($this->audience !== 'guest') {
            $mail->line('**Guest:** '.($b->customer?->name ?? '—').($this->audience === 'admin' ? ' · '.($b->customer?->email ?? '') : ''));
        }
        if ($this->audience !== 'host') {
            $mail->line('**Host:** '.($b->host?->name ?? '—'));
        }
        // The address only once the stay is confirmed.
        if (in_array($b->status->value, ['confirmed', 'checked_in', 'completed'], true)) {
            $mail->line('**Address:** '.$b->listing->fullAddress());
        }
        foreach ($b->invoices as $invoice) {
            if ($this->audience === 'host' && $invoice->type->value === 'booking_invoice') {
                continue;   // the guest's tax invoice is theirs
            }
            $mail->line('**'.$invoice->type->label().':** '.URL::temporarySignedRoute('signed.invoice', now()->addDays(30), $invoice));
        }

        return $mail->action('Open booking', $this->link());
    }

    public function toAlert(object $notifiable): Alert
    {
        $b = $this->booking;

        return new Alert(
            key: 'booking_update',
            title: $this->title().' · '.$b->reference,
            body: $this->headline(),
            vars: [
                $notifiable->name ?? 'there',
                $b->reference,
                $b->listing->title,
                $this->dates($b),
                $this->headline(),
            ],
            url: $this->link(),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->headline(),
            'reference' => $this->booking->reference,
            'booking_reference' => $this->booking->reference,
            'event' => $this->event,
            'url' => $this->link(),
        ];
    }
}
