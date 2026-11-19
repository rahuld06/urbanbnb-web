<?php

declare(strict_types=1);

namespace App\Services\Payments\Data;

final readonly class PayoutResult
{
    public const PROCESSING = 'processing';
    public const PROCESSED = 'processed';
    public const FAILED = 'failed';

    public function __construct(
        public string $state,               // one of the constants above
        public string $reference,           // pout_… / trf_… / tr_…
        public ?string $rawStatus = null,
        public ?string $utr = null,
        public ?string $mode = null,
        public ?string $destination = null,
        public ?string $destinationLabel = null,
        public ?string $failureReason = null,
    ) {}

    public function isProcessed(): bool { return $this->state === self::PROCESSED; }
    public function isFailed(): bool { return $this->state === self::FAILED; }
}
