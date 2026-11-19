<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Notify\LogSms;
use App\Services\Notify\NotifyManager;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SMS to a verified phone number. A text to an unverified number would be a text
 * to whoever typed it in, so those are never sent. Failures are logged and
 * swallowed: a down SMS provider must not undo the booking confirmation or make
 * the queue retry the email as well.
 */
final class SmsChannel
{
    public function __construct(private readonly NotifyManager $notify) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notifiable->phone || ! $notifiable->is_phone_verified
            || ! $notifiable->wantsChannel('sms')) {
            return;
        }

        try {
            $this->notify->sms()->send($notifiable->phone, $notification->toAlert($notifiable));
        } catch (Throwable $e) {
            Log::warning('notify.sms_failed', ['user' => $notifiable->id, 'to' => LogSms::mask($notifiable->phone), 'error' => $e->getMessage()]);
        }
    }
}
