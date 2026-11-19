<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Notify\NotifyManager;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Push to every device the person has signed in on. Dead tokens are removed as they are discovered. */
final class PushChannel
{
    public function __construct(private readonly NotifyManager $notify) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notifiable->wantsChannel('push')) {
            return;
        }

        $alert = $notification->toAlert($notifiable);
        $gateway = $this->notify->push();

        foreach ($notifiable->deviceTokens()->get() as $device) {
            try {
                if (! $gateway->send($device->token, $device->platform, $alert)) {
                    $device->delete();
                }
            } catch (Throwable $e) {
                Log::warning('notify.push_failed', ['user' => $notifiable->id, 'device' => $device->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
