<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Twilio Programmable SMS. Sends the plain text of the alert. */
final class TwilioSms implements SmsGateway
{
    public function send(string $e164Phone, Alert $alert): void
    {
        $cfg = config('notify.sms.twilio');

        if (empty($cfg['sid']) || empty($cfg['token']) || empty($cfg['from'])) {
            return;
        }

        $response = Http::timeout(10)->asForm()->withBasicAuth($cfg['sid'], $cfg['token'])
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$cfg['sid']}/Messages.json", [
                'To' => $e164Phone,
                'From' => $cfg['from'],
                'Body' => mb_substr($alert->body, 0, 320),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Twilio refused the message: '.mb_substr($response->body(), 0, 300));
        }
    }
}
