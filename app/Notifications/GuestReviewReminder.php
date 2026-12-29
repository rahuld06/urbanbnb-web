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

/** To the host, after a guest has left, until they review the guest or the window closes. */
final class GuestReviewReminder extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push'], 'review_requests');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->hostMail('Review your guest, '.$this->booking->customer->name)
            ->greeting('How was your guest?')
            ->line($this->booking->customer->name.' stayed at '.$this->booking->listing->title.' ('.$this->dates($this->booking).').')
            ->line('A short review helps other hosts decide on future requests. It takes a minute.')
            ->action('Review your guest', route('host.guest-reviews'))
            ->line('Guest reviews close '.\App\Services\Reviews\ReviewService::windowDays().' days after check-out.');
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'guest_review_reminder',
            title: 'Review your guest',
            body: $this->booking->customer->name.' stayed at '.$this->booking->listing->title.'. Tell other hosts what they were like.',
            url: route('host.guest-reviews'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return ['reference' => $this->booking->reference, 'title' => 'Review your guest', 'body' => $this->booking->customer->name.' stayed at '.$this->booking->listing->title.'. Tell other hosts what they were like.'];
    }
}
