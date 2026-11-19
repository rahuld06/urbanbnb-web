<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\EscrowTransaction;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EscrowReleaseFailed extends Notification
{
    public function __construct(public readonly EscrowTransaction $escrow, public readonly string $error) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject("Escrow payout failed: {$this->escrow->reference}")
            ->line("Automated release for {$this->escrow->reference} failed after all retries.")
            ->line("Error: {$this->error}")
            ->action('Open in admin', url("/admin/escrow-transactions/{$this->escrow->getKey()}"));
    }
}
