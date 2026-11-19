<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Cloud API. A business may only open a conversation with an approved
 * template, so the wording lives in Meta's template manager; this fills in the
 * body parameters in order. A notification with no template configured is not sent.
 */
final class MetaWhatsApp implements WhatsAppGateway
{
    public function send(string $e164Phone, Alert $alert): void
    {
        $cfg = config('notify.whatsapp.meta');
        $template = $cfg['templates'][$alert->key] ?? null;

        if (empty($cfg['token']) || empty($cfg['phone_number_id']) || $template === null) {
            return;
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'to' => ltrim($e164Phone, '+'),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $cfg['language']],
            ],
        ];

        if ($alert->vars !== []) {
            $body['template']['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn ($v) => ['type' => 'text', 'text' => mb_substr((string) $v, 0, 200)],
                    array_values($alert->vars),
                ),
            ]];
        }

        $response = Http::timeout(10)->withToken($cfg['token'])
            ->post("https://graph.facebook.com/{$cfg['version']}/{$cfg['phone_number_id']}/messages", $body);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp refused the message: '.mb_substr($response->body(), 0, 300));
        }
    }
}
