<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Concerns\BuildsUrbanMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The signed link expires in an hour. Long enough for someone who checks email
 * at lunch, short enough that a forwarded message is not a permanent key.
 */
final class VerifyEmail extends Notification implements ShouldQueue
{
    use BuildsUrbanMail, Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return $this->mail('Confirm your email address')
            ->greeting('One tap and you are done')
            ->line('Confirming this address is how we reach you with booking confirmations, '
                .'check-in codes and refunds. A wrong address means none of that arrives.')
            ->action('Confirm my email', $url)
            ->line('The link works for one hour. If you did not create an UrbanBNB account, '
                .'ignore this and nothing happens.');
    }
}
