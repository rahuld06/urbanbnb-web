<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\VerificationDocument;
use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the person whose KYC file was rejected: a guest's ID, or one of a host's documents. */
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
        $label = $this->document->type->label();
        $mail = $this->{$this->isGuestId() ? 'mail' : 'hostMail'}('Please send your '.$label.' again')
            ->greeting('One document needs replacing')
            ->line('We could not accept the '.$label.' you sent.')
            ->line('**Why:** '.$this->reason);

        if ($this->isGuestId()) {
            return $mail
                ->line('Upload a clear photo of your Aadhaar, driving licence or passport. You can book again as soon as it is sent.')
                ->action('Upload my ID', route('kyc'));
        }

        return $mail
            ->line('Send a new one and we will check it, usually within a day. '
                .'Your account cannot be approved until all required documents pass.')
            ->action('Send a new file', url('/host/verification'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->isGuestId() ? 'Your ID was not accepted' : 'Document rejected',
            'body' => $this->document->type->label().' — '.$this->reason,
            'url' => $this->isGuestId() ? route('kyc') : url('/host/verification'),
        ];
    }

    private function isGuestId(): bool
    {
        return $this->document->type->isGuestId();
    }
}
