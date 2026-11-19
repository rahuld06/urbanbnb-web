<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Notify\LogSms;
use App\Services\Notify\NotifyManager;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** WhatsApp, only for people who opted in, to a verified number. See SmsChannel for why failures are swallowed. */
final class WhatsAppChannel
{
    public function __construct(private readonly NotifyManager $notify) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notifiable->phone || ! $notifiable->is_phone_verified
            || ! $notifiable->wantsChannel('whatsapp')) {
            return;
        }

        try {
            $this->notify->whatsapp()->send($notifiable->phone, $notification->toAlert($notifiable));
        } catch (Throwable $e) {
            Log::warning('notify.whatsapp_failed', ['user' => $notifiable->id, 'to' => LogSms::mask($notifiable->phone), 'error' => $e->getMessage()]);
        }
    }
}
