<?php

declare(strict_types=1);

namespace App\Services\Payments\Data;

/** What the client needs to open the provider's payment UI. */
final readonly class CheckoutSession
{
    /** @param array<string, mixed> $clientPayload */
    public function __construct(
        public string $provider,
        public string $orderId,
        public array $clientPayload,
    ) {}

    public function toArray(): array
    {
        return ['provider' => $this->provider, ...$this->clientPayload];
    }
}
