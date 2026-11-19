<?php

declare(strict_types=1);

namespace App\Services\Notify;


/** Sends one SMS. Implementations throw on failure; the channel logs it and moves on. */
interface SmsGateway
{
    public function send(string $e164Phone, Alert $alert): void;
}
