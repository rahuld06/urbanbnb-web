<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Listing;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the host when a listing is published or sent back. */
final class ListingReviewed extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly Listing $listing,
        public readonly bool $approved,
        public readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->approved) {
            return $this->hostMail($this->listing->title.' is live')
                ->greeting('Your place is published')
                ->line($this->listing->title.' is now visible to guests and can be booked.')
                ->line('Keep your calendar honest and answer requests within '.\App\Support\Settings::get('host_response_window_hours').' hours, '
                    .'or they expire and the guest is refunded.')
                ->action('View your listing', url('/stays/'.$this->listing->public_id));
        }

        return $this->hostMail('Changes needed: '.$this->listing->title)
            ->greeting('We sent your listing back')
            ->line('Before '.$this->listing->title.' can go live, something needs changing.')
            ->line('**Our note:** '.($this->reason ?: 'Please review the listing and submit it again.'))
            ->action('Edit the listing', url('/host/listings'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->approved ? 'Listing published' : 'Listing needs changes',
            'body' => $this->listing->title,
        ];
    }
}
