<?php

declare(strict_types=1);

namespace App\Contracts\Payments;

use App\Models\EscrowTransaction;
use App\Models\HostProfile;
use App\Services\Payments\Data\PayoutResult;

/** Moves held money to the host. */
interface PayoutGateway
{
    public function name(): string;

    /** Can this host be paid right now through this driver? */
    public function isReady(HostProfile $profile): bool;

    /** Hook after capture (Route creates its on-hold transfer here). */
    public function afterCapture(EscrowTransaction $escrow): void;

    /** Start the payout. Must be idempotent for the same escrow + payout_attempt. */
    public function initiate(EscrowTransaction $escrow, string $idempotencyKey): PayoutResult;

    /** Re-read the payout from the gateway (reconciliation). */
    public function fetch(EscrowTransaction $escrow): PayoutResult;

    /** Extra refund parameters (Route must reverse its transfer). */
    public function refundOptions(EscrowTransaction $escrow): array;

    /** Can part of a booking be refunded while the host still gets the rest? */
    public function supportsPartialRefund(): bool;
}
