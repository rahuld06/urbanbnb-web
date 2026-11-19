<?php

declare(strict_types=1);

namespace App\Services\Notify;


/** Sends one WhatsApp template message. */
interface WhatsAppGateway
{
    public function send(string $e164Phone, Alert $alert): void;
}
