<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\EscrowTransaction;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest whenever money goes back, in full or in part. */
final class RefundIssued extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly EscrowTransaction $escrow,
        public readonly int $amountMinor,
        public readonly string $reason,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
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

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->escrow->reference,
            'title' => 'Refund issued',
            'body' => $this->inr($this->amountMinor),
        ];
    }
}
