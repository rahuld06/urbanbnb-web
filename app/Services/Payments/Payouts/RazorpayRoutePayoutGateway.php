<?php

declare(strict_types=1);

namespace App\Services\Payments\Payouts;

use App\Contracts\Payments\PayoutGateway;
use App\Enums\PayoutDriver;
use App\Exceptions\EscrowException;
use App\Models\EscrowTransaction;
use App\Models\HostProfile;
use App\Services\Payments\Data\PayoutResult;
use App\Services\Payments\Razorpay\RazorpayClient;

/**
 * ALTERNATIVE DRIVER. At capture, the host's share is transferred to their
 * Route linked account with on_hold=1, so it stays in Razorpay's nodal account,
 * not the admin's. Release = lift the hold; Razorpay then settles to the host.
 */
final class RazorpayRoutePayoutGateway implements PayoutGateway
{
    public function __construct(private readonly RazorpayClient $api) {}

    public function name(): string
    {
        return PayoutDriver::RazorpayRoute->value;
    }

    public function isReady(HostProfile $profile): bool
    {
        return $profile->razorpay_linked_account_id !== null && $profile->razorpay_route_active;
    }

    public function afterCapture(EscrowTransaction $escrow): void
    {
        if ($escrow->payout_reference !== null) {
            return;
        }
        $profile = $escrow->host->hostProfile;
        if (! $profile || ! $this->isReady($profile)) {
            throw new EscrowException('Host has no active Route account.', 'PAYOUT_DESTINATION_MISSING', 409);
        }

        $existing = $this->api->get("/payments/{$escrow->gateway_payment_id}/transfers")['items'] ?? [];
        $transfer = collect($existing)->first(fn ($t) => ($t['notes']['escrow_reference'] ?? null) === $escrow->reference)
            ?? ($this->api->post("/payments/{$escrow->gateway_payment_id}/transfers", [
                'transfers' => [[
                    'account' => $profile->razorpay_linked_account_id,
                    'amount' => $escrow->payableToHostMinor(),
                    'currency' => $escrow->currency,
                    'on_hold' => true,
                    'notes' => ['escrow_reference' => $escrow->reference],
                ]],
            ])['items'][0]);

        $escrow->forceFill([
            'payout_reference' => $transfer['id'],
            'payout_destination' => $profile->razorpay_linked_account_id,
            'payout_status' => 'on_hold',
        ])->save();
    }

    public function initiate(EscrowTransaction $escrow, string $idempotencyKey): PayoutResult
    {
        $transfer = $this->api->patch("/transfers/{$escrow->payout_reference}", ['on_hold' => false]);

        return $this->map($transfer);
    }

    public function fetch(EscrowTransaction $escrow): PayoutResult
    {
        return $this->map($this->api->get("/transfers/{$escrow->payout_reference}"));
    }

    /**
     * Refunding a Route payment must also reverse the on-hold transfer.
     * reverse_all takes back the entire transfer, so it is only correct for a
     * full refund. Partial settlements are refused here rather than quietly
     * taking the host's whole payout back.
     */
    public function refundOptions(EscrowTransaction $escrow): array
    {
        return $escrow->payout_reference ? ['reverse_all' => 1] : [];
    }

    public function supportsPartialRefund(): bool
    {
        return false;
    }

    private function map(array $t): PayoutResult
    {
        return new PayoutResult(
            state: empty($t['on_hold']) && ($t['status'] ?? '') !== 'failed' ? PayoutResult::PROCESSED
                : (($t['status'] ?? '') === 'failed' ? PayoutResult::FAILED : PayoutResult::PROCESSING),
            reference: (string) $t['id'],
            rawStatus: $t['status'] ?? null,
            utr: $t['recipient_settlement_id'] ?? null,
            destination: $t['recipient'] ?? null,
            destinationLabel: 'Razorpay Route',
        );
    }
}
