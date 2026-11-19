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

/** To the guest when the host reports damage against the deposit. Staff decide; nothing is taken yet. */
final class DepositClaimed extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking,
        public readonly int $claimMinor = 0) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push'], null);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('A claim was made against your deposit')
            ->greeting('Your host reported damage')
            ->line('The host of '.$this->booking->listing->title.' claimed '.$this->inr($this->claimMinor).' from your security deposit.')
            ->line('Nothing has been taken. Our team reviews the claim and will contact you both before anything is decided.')
            ->line('If you have photos or messages from the stay, reply to this email or open the conversation with your host.')
            ->action('See your trips', route('trips'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'deposit_claimed',
            title: 'Your host reported damage',
            body: 'A claim of '.$this->inr($this->claimMinor).' was made against your deposit. Our team will review it.',
            url: route('trips'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return ['reference' => $this->booking->reference, 'title' => 'Your host reported damage', 'body' => 'A claim of '.$this->inr($this->claimMinor).' was made against your deposit. Our team will review it.'];
    }
}
