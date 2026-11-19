<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\EscrowTransaction;
use App\Notifications\Concerns\BuildsUrbanMail;
use App\Notifications\Concerns\UsesChannels;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest whenever money goes back, in full or in part. */
final class RefundIssued extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly EscrowTransaction $escrow,
        public readonly int $amountMinor,
        public readonly string $reason,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push', 'sms', 'whatsapp']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->escrow->booking;
        $partial = $this->amountMinor < $this->escrow->gross_amount_minor;

        return $this->mail('Refund of '.$this->inr($this->amountMinor).' on its way')
            ->greeting($partial ? 'A partial refund is on its way' : 'Your refund is on its way')
            ->line('We have refunded '.$this->inr($this->amountMinor).' for '.$booking->listing->title.'.')
            ->line('**Stay:** '.$this->dates($booking))
            ->line('**Reason:** '.$this->reason)
            ->line('It goes back to the card or account you paid from, usually within five to seven working days. '
                .'Your credit note is on the trips page.')
            ->action('View your trips', url('/trips'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'refund_issued',
            title: 'Refund issued',
            body: $this->inr($this->amountMinor).' is on its way back to you.',
            vars: [$this->inr($this->amountMinor), $this->escrow->booking->reference],
            url: route('trips'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->escrow->reference,
            'title' => 'Refund issued',
            'body' => $this->inr($this->amountMinor),
        ];
    }
}
