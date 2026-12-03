<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\User;

/** Shared by the observer-driven alerts: queued, three tries, email + in-app + push. */
trait ObserverAlert
{
    use BuildsUrbanMail, UsesChannels;

    public int $tries = 3;

    /** Seconds to wait before the second and third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? $this->channelsFor($notifiable, ['mail', 'database'], ['push']) : ['mail'];
    }

    public function toArray(object $notifiable): array
    {
        $alert = $this->toAlert($notifiable);

        return ['title' => $alert->title, 'body' => $alert->body, 'event' => $alert->key, 'url' => $alert->url];
    }
}
