<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Log;

final class LogPush implements PushGateway
{
    public function send(string $deviceToken, string $platform, Alert $alert): bool
    {
        Log::info('notify.push (log driver, not sent)', ['platform' => $platform, 'key' => $alert->key, 'title' => $alert->title]);

        return true;
    }
}
