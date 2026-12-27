<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the applicant when their host account is approved or sent back. */
final class HostApplicationReviewed extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(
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
            return $this->hostMail('You are approved to host on UrbanBNB')
                ->greeting('Welcome aboard')
                ->line('Your documents checked out and your host account is approved.')
                ->line('You can publish listings now. Guests pay us when they book, and we send your '
                    .'share to your bank '.\App\Support\PayoutTiming::afterShort().'.')
                ->action('Add your first place', url('/host/listings/create'));
        }

        return $this->hostMail('About your UrbanBNB host application')
            ->greeting('We need something changed')
            ->line('We could not approve your host account yet.')
            ->line('**What we need:** '.($this->reason ?: 'Please check your documents and send them again.'))
            ->line('Send the corrected documents and we will look again, usually within a day.')
            ->action('Open verification', url('/host/verification'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->approved ? 'Host account approved' : 'Host application needs changes',
            'body' => $this->reason,
        ];
    }
}
