<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest, once the host has accepted and the money is captured. */
final class BookingConfirmed extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->booking->listing;

        return $this->mail('Confirmed: '.$listing->title)
            ->greeting('Your stay is confirmed')
            ->line($listing->title.' in '.$listing->city.' is booked for '.$this->dates($this->booking).'.')
            ->line('**Address:** '.$listing->fullAddress())
            ->line('**Total paid:** '.$this->inr($this->booking->total_price_minor))
            ->line('We are holding that money. The host is paid 24 hours after you check in, '
                .'so if anything is wrong when you arrive, tell us within that window.')
            ->line('Your check-in code is on your trips page. Show it to the host on arrival.')
            ->action('View your trip', url('/trips'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->booking->reference,
            'title' => 'Booking confirmed',
            'body' => $this->booking->listing->title.' · '.$this->dates($this->booking),
        ];
    }
}
