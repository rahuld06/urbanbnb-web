<?php

declare(strict_types=1);

namespace App\Services\Payments\Data;

use Carbon\CarbonInterface;

final readonly class AuthorizationResult
{
    public function __construct(
        public string $paymentId,
        public int $amountMinor,
        public ?string $method = null,
        public ?CarbonInterface $expiresAt = null,
    ) {}
}
