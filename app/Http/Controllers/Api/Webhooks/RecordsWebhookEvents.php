<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhooks;

use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Response;
use Throwable;

/** Dedupe + bookkeeping shared by every provider's webhook controller. */
trait RecordsWebhookEvents
{
    private function processOnce(string $provider, string $eventId, string $type, array $payload, callable $handler): Response
    {
        try {
            $record = WebhookEvent::query()->create([
                'id' => "{$provider}:{$eventId}",
                'provider' => $provider,
                'type' => $type,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response('Already received', 200);
        }

        try {
            $handler();
            $record->forceFill(['processed_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            $record->delete(); // let the provider's retry be processed

            return response('Handler error', 500);
        }

        return response('OK', 200);
    }
}
