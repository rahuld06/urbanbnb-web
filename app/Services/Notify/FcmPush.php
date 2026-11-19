<?php

declare(strict_types=1);

namespace App\Services\Notify;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging, HTTP v1. Authenticates as a service account: a
 * short-lived signed JWT is exchanged for a one-hour OAuth token, which is cached.
 * The account's private key is read from a file outside the web root and is never
 * stored in the database or logged.
 */
final class FcmPush implements PushGateway
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const CACHE_KEY = 'notify.fcm.access_token';

    public function send(string $deviceToken, string $platform, Alert $alert): bool
    {
        $cfg = config('notify.push.fcm');

        if (empty($cfg['project_id']) || empty($cfg['credentials'])) {
            return true;   // not configured: nothing to send, and the token is not at fault
        }

        $message = [
            'token' => $deviceToken,
            'notification' => ['title' => mb_substr($alert->title, 0, 80), 'body' => mb_substr($alert->body, 0, 240)],
            // The apps read "type" and "url" to open the right screen. Values must be strings.
            'data' => array_filter(['type' => $alert->key, 'url' => $alert->url], fn ($v) => $v !== null),
            'android' => ['priority' => 'HIGH', 'notification' => ['channel_id' => $cfg['android_channel']]],
            'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
        ];

        $response = Http::timeout(10)->withToken($this->accessToken($cfg['credentials']))
            ->post("https://fcm.googleapis.com/v1/projects/{$cfg['project_id']}/messages:send", ['message' => $message]);

        if ($response->successful()) {
            return true;
        }

        $status = $response->json('error.status');
        $detail = collect($response->json('error.details') ?? [])->pluck('errorCode')->filter()->first();

        // The device uninstalled the app or the token rotated: forget it.
        if ($response->status() === 404 || $detail === 'UNREGISTERED' || $status === 'NOT_FOUND') {
            return false;
        }
        if ($status === 'INVALID_ARGUMENT' && str_contains((string) $response->json('error.message'), 'registration token')) {
            return false;
        }

        // 401 usually means our cached token went stale early. Drop it so the next send fetches a new one.
        if ($response->status() === 401) {
            Cache::forget(self::CACHE_KEY);
        }

        throw new RuntimeException('FCM refused the push ('.$response->status().'): '.mb_substr($response->body(), 0, 300));
    }

    private function accessToken(string $credentialsPath): string
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(50), function () use ($credentialsPath) {
            $json = is_file($credentialsPath) ? json_decode((string) file_get_contents($credentialsPath), true) : null;

            if (! is_array($json) || empty($json['private_key']) || empty($json['client_email'])) {
                throw new RuntimeException('FCM_CREDENTIALS does not point to a service-account JSON file.');
            }

            $now = time();
            $assertion = JWT::encode([
                'iss' => $json['client_email'],
                'scope' => self::SCOPE,
                'aud' => $json['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], $json['private_key'], 'RS256');

            $response = Http::asForm()->timeout(10)->post($json['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Could not get a Google access token for FCM.');
            }

            return (string) $response->json('access_token');
        });
    }
}
