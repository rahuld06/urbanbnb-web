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

/** To the guest when their security deposit goes back. */
final class DepositReturned extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking,
        public readonly int $amountMinor = 0) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push'], null);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Your deposit of '.$this->inr($this->amountMinor).' is on its way back')
            ->greeting('Your security deposit is being returned')
            ->line($this->inr($this->amountMinor).' for '.$this->booking->listing->title.' ('.$this->dates($this->booking).').')
            ->line('It reaches the account you paid from, usually within 5 to 7 working days.')
            ->action('See your trips', route('trips'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'deposit_returned',
            title: 'Deposit returned',
            body: $this->inr($this->amountMinor).' security deposit for '.$this->booking->listing->title.' is on its way back.',
            url: route('trips'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return ['reference' => $this->booking->reference, 'title' => 'Deposit returned', 'body' => $this->inr($this->amountMinor).' security deposit for '.$this->booking->listing->title.' is on its way back.'];
    }
}
