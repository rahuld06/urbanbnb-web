<?php

declare(strict_types=1);

namespace App\Services\Notify;


/** Sends one push notification. Returns false when the device token is dead and should be forgotten. */
interface PushGateway
{
    public function send(string $deviceToken, string $platform, Alert $alert): bool;
}
