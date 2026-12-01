<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Log;

/** Default for all three channels: record what would be sent, send nothing. */
final class LogSms implements SmsGateway
{
    public function send(string $e164Phone, Alert $alert): void
    {
        Log::info('notify.sms (log driver, not sent)', ['to' => self::mask($e164Phone), 'key' => $alert->key, 'text' => $alert->body]);
    }

    public static function mask(string $phone): string
    {
        return substr($phone, 0, 3).str_repeat('*', max(0, strlen($phone) - 5)).substr($phone, -2);
    }
}
