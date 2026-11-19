<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\VerificationDocument;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the host when one of their KYC files is rejected. */
final class VerificationDocumentRejected extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function __construct(
        public readonly VerificationDocument $document,
        public readonly string $reason,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Please send your '.$this->document->type->label().' again')
            ->greeting('One document needs replacing')
            ->line('We could not accept the '.$this->document->type->label().' you sent.')
            ->line('**Why:** '.$this->reason)
            ->line('Send a new one and we will check it, usually within a day. '
                .'Your account cannot be approved until all required documents pass.')
            ->action('Send a new file', url('/host/verification'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Document rejected',
            'body' => $this->document->type->label().' — '.$this->reason,
        ];
    }
}
