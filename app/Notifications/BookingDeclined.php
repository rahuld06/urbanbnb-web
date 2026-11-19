<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest when a host declines, or lets the request expire. */
final class BookingDeclined extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly Booking $booking,
        public readonly bool $expired = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Not available: '.$this->booking->listing->title)
            ->greeting($this->expired ? 'That host did not reply in time' : 'That booking was declined')
            ->line($this->booking->listing->title.' is not available for '.$this->dates($this->booking).'.')
            ->line('**Nothing has been charged.** Any hold on your card has been released, and a refund, '
                .'if one was taken, reaches your bank within five to seven working days.')
            ->action('Find another stay', url('/'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->booking->reference,
            'title' => $this->expired ? 'Request expired' : 'Booking declined',
            'body' => $this->booking->listing->title,
        ];
    }
}
