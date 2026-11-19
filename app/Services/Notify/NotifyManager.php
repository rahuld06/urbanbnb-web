<?php

declare(strict_types=1);

namespace App\Services\Notify;

/** Picks the configured driver for each channel. */
final class NotifyManager
{
    public function sms(): SmsGateway
    {
        return match (config('notify.sms.driver')) {
            'msg91' => new Msg91Sms,
            'twilio' => new TwilioSms,
            default => new LogSms,
        };
    }

    public function whatsapp(): WhatsAppGateway
    {
        return config('notify.whatsapp.driver') === 'meta' ? new MetaWhatsApp : new LogWhatsApp;
    }

    public function push(): PushGateway
    {
        return config('notify.push.driver') === 'fcm' ? new FcmPush : new LogPush;
    }
}
