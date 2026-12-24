<?php

declare(strict_types=1);

namespace App\Contracts\Payments;

use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Services\Escrow\PriceQuote;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Payments\Data\CheckoutSession;

/** Collects guest money with authorise-then-capture semantics. */
interface PaymentGateway
{
    public function name(): string;

    /** Create the order / intent. Must use MANUAL capture. */
    public function createCheckout(Booking $booking, PriceQuote $quote, string $escrowReference): CheckoutSession;

    /** Rebuild the client payload for the order already opened for this booking. */
    public function resumeCheckout(Booking $booking, EscrowTransaction $escrow): CheckoutSession;

    /**
     * Verify what the client reports after paying. Return null when the
     * provider only confirms via webhook.
     *
     * @param array<string, mixed> $payload
     */
    public function confirmFromClient(EscrowTransaction $escrow, array $payload): ?AuthorizationResult;

    /** @return string gateway payment id */
    public function capture(EscrowTransaction $escrow): string;

    /** @return string gateway refund id */
    public function refund(EscrowTransaction $escrow, int $amountMinor, string $reason): string;

    /** Release an authorisation that will never be captured. */
    public function void(EscrowTransaction $escrow): void;
}
