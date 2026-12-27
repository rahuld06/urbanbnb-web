<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Message;
use App\Models\MessageThread;
use App\Notifications\Concerns\BuildsUrbanMail;
use App\Notifications\Concerns\UsesChannels;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To whoever did not send it. */
final class NewMessage extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly MessageThread $thread,
        public readonly Message $message,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push'], 'messages');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sender = $this->message->sender?->name ?? 'UrbanBNB';
        $booking = $this->thread->booking;

        return $this->mail('New message about '.$this->thread->listing->title)
            ->greeting('You have a message from '.$sender)
            ->line('**About:** '.$this->thread->listing->title.', '.$this->dates($booking))
            ->line('> '.$this->preview($notifiable, 300))
            ->action('Reply', route('messages.show', $this->thread))
            ->line('Replies stay on UrbanBNB so there is a record if anything goes wrong.');
    }

    /** The text, or what was sent when there is none. */
    private function preview(object $notifiable, int $limit): string
    {
        if (trim((string) $this->message->body) !== '') {
            return (string) str($this->thread->bodyFor($notifiable, $this->message))->limit($limit);
        }

        return match ($this->message->attachment_kind) {
            'photo' => '📷 Photo',
            'video' => '🎥 Video',
            default => 'New message',
        };
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'new_message',
            title: ($this->message->sender?->name ?? 'UrbanBNB').' sent you a message',
            body: $this->preview($notifiable, 100),
            url: route('messages.show', $this->thread),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'New message from '.($this->message->sender?->name ?? 'UrbanBNB'),
            'body' => $this->preview($notifiable, 80),
            'thread' => $this->thread->id,
            'booking_reference' => $this->thread->booking?->reference,
            'url' => route('messages.show', $this->thread),
        ];
    }
}
