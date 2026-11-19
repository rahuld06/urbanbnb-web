<?php

declare(strict_types=1);

namespace App\Services\Payments\Razorpay;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin REST client for Razorpay (payments) and RazorpayX (payouts).
 * Uses Laravel's HTTP client rather than the SDK: RazorpayX payouts are not
 * covered by the PHP SDK, and Http::fake() makes every call testable.
 */
final class RazorpayClient
{
    public function __construct(
        private readonly string $keyId,
        private readonly string $keySecret,
        private readonly string $baseUrl = 'https://api.razorpay.com/v1',
    ) {}

    public static function payments(): self
    {
        $c = config('payments.razorpay');

        return new self((string) $c['key_id'], (string) $c['key_secret'], $c['base_url']);
    }

    public static function payouts(): self
    {
        $c = config('payments.razorpayx');

        return new self((string) $c['key_id'], (string) $c['key_secret'], $c['base_url']);
    }

    public function get(string $path, array $query = []): array
    {
        return $this->send(fn (PendingRequest $r) => $r->get($path, $query));
    }

    /** @param array<string, string> $headers e.g. X-Payout-Idempotency */
    public function post(string $path, array $body = [], array $headers = []): array
    {
        return $this->send(fn (PendingRequest $r) => $r->withHeaders($headers)->post($path, $body));
    }

    public function patch(string $path, array $body = []): array
    {
        return $this->send(fn (PendingRequest $r) => $r->patch($path, $body));
    }

    private function send(callable $call): array
    {
        $request = Http::baseUrl($this->baseUrl)
            ->withBasicAuth($this->keyId, $this->keySecret)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(25);

        try {
            /** @var Response $response */
            $response = $call($request);
        } catch (ConnectionException $e) {
            throw new RazorpayException('Razorpay unreachable: '.$e->getMessage());
        }

        if ($response->failed()) {
            $error = $response->json('error') ?? [];
            throw new RazorpayException(
                (string) ($error['description'] ?? 'Razorpay request failed'),
                $error['code'] ?? null,
                $response->status(),
                (array) $response->json(),
            );
        }

        return (array) $response->json();
    }

    // ── Signatures ───────────────────────────────────────────────────────────

    /** Checkout success callback: HMAC_SHA256(order_id|payment_id, key_secret). */
    public static function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('payments.razorpay.key_secret'));

        return hash_equals($expected, $signature);
    }

    /** Webhooks: HMAC_SHA256(raw body, webhook secret). */
    public static function verifyWebhookSignature(string $rawBody, string $signature, string $secret): bool
    {
        return $secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }
}
