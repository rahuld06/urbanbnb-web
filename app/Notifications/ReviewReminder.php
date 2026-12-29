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

/** To the guest, a few days after check-out, until they review or the window closes. */
final class ReviewReminder extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push'], 'review_requests');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('How was '.$this->booking->listing->title.'?')
            ->greeting('How was your stay?')
            ->line('You stayed at '.$this->booking->listing->title.' ('.$this->dates($this->booking).').')
            ->line('A few honest sentences help the next guest decide, and tell the host what to keep doing.')
            ->action('Write your review', route('reviews.create', $this->booking))
            ->line('Reviews close '.\App\Services\Reviews\ReviewService::windowDays().' days after check-out.')
            ->line('You can switch these reminders off under your profile, in email preferences.');
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'review_reminder',
            title: 'How was your stay?',
            body: $this->booking->listing->title.'. Your review helps the next guest.',
            url: route('reviews.create', $this->booking),
        );
    }

    public function toArray(object $notifiable): array
    {
        return ['reference' => $this->booking->reference, 'title' => 'How was your stay?', 'body' => $this->booking->listing->title.'. Your review helps the next guest.'];
    }
}
