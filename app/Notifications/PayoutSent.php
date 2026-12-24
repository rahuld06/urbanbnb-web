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

/** To the host when money actually leaves for their bank. */
final class PayoutSent extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly EscrowTransaction $escrow) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push', 'sms', 'whatsapp']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->escrow->booking;

        return $this->hostMail('Payout sent: '.$this->inr($this->escrow->payableToHostMinor()))
            ->greeting('Your payout is on its way')
            ->line('We have sent '.$this->inr($this->escrow->payableToHostMinor())
                .' for '.$booking->listing->title.'.')
            ->line('**Stay:** '.$this->dates($booking))
            ->line('**Commission deducted:** '.$this->inr($this->escrow->platform_commission_minor))
            ->when($this->escrow->payout_utr !== null,
                fn (MailMessage $message) => $message->line('**Bank reference:** '.$this->escrow->payout_utr))
            ->line('Most payouts land the same day. Your statement is on the host desk.')
            ->action('Open host desk', route('host.dashboard'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'payout_sent',
            title: 'Payout sent',
            body: $this->inr($this->escrow->payableToHostMinor()).' is on its way to your bank.',
            vars: [$this->inr($this->escrow->payableToHostMinor()), $this->escrow->booking->listing->title],
            url: route('host.dashboard'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->escrow->reference,
            'title' => 'Payout sent',
            'body' => $this->inr($this->escrow->payableToHostMinor()),
        ];
    }
}
