<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * MSG91 Flow API. An Indian SMS must use a DLT-registered template, so the
 * message text lives in MSG91 and this only supplies the variables, in order
 * as VAR1, VAR2… A notification with no template id configured is not sent.
 */
final class Msg91Sms implements SmsGateway
{
    public function send(string $e164Phone, Alert $alert): void
    {
        $cfg = config('notify.sms.msg91');
        $template = $cfg['templates'][$alert->key] ?? null;

        if (empty($cfg['authkey']) || empty($cfg['sender']) || $template === null) {
            return;   // not configured for this message: silently skip, as a log line would only be noise
        }

        $recipient = ['mobiles' => ltrim($e164Phone, '+')];
        foreach (array_values($alert->vars) as $i => $value) {
            $recipient['VAR'.($i + 1)] = mb_substr((string) $value, 0, 120);
        }

        $response = Http::timeout(10)
            ->withHeaders(['authkey' => $cfg['authkey'], 'accept' => 'application/json'])
            ->post('https://control.msg91.com/api/v5/flow/', [
                // MSG91 has called this flow_id and, in the v5 docs, template_id. Both are sent.
                'template_id' => $template,
                'flow_id' => $template,
                'sender' => $cfg['sender'],
                'short_url' => '0',
                'recipients' => [$recipient],
            ]);

        // MSG91 answers 200 with {"type":"error"} for a bad template, so look at the body too.
        if ($response->failed() || ($response->json('type') === 'error')) {
            throw new RuntimeException('MSG91 refused the message: '.mb_substr($response->body(), 0, 300));
        }
    }
}
