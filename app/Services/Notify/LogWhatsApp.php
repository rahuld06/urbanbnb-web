<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Log;

final class LogWhatsApp implements WhatsAppGateway
{
    public function send(string $e164Phone, Alert $alert): void
    {
        Log::info('notify.whatsapp (log driver, not sent)', ['to' => LogSms::mask($e164Phone), 'key' => $alert->key, 'vars' => $alert->vars]);
    }
}
