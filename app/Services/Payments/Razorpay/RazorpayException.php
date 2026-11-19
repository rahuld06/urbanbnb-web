<?php

declare(strict_types=1);

namespace App\Services\Payments\Razorpay;

use RuntimeException;

final class RazorpayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $gatewayCode = null,
        public readonly int $httpStatus = 0,
        public readonly array $body = [],
    ) {
        parent::__construct($message);
    }
}
