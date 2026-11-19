<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class EscrowException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'ESCROW_ERROR',
        public readonly int $status = 422,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self("Escrow cannot move from {$from} to {$to}.", 'ESCROW_INVALID_TRANSITION', 409);
    }

    public static function datesUnavailable(): self
    {
        return new self('Those dates were just booked. Please choose different dates.', 'DATES_UNAVAILABLE', 409);
    }

    public static function hostCannotReceivePayouts(): self
    {
        return new self('This host cannot accept bookings right now.', 'HOST_PAYOUTS_DISABLED', 422);
    }
}
