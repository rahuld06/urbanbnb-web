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
 * DEFAULT DRIVER. Held funds sit in the admin's account; this driver pays the
 * host's bank account (IMPS/NEFT) or UPI ID from the admin's RazorpayX account.
 *
 * Payouts are asynchronous: the create call usually returns "processing" /
 * "queued", and the UTR arrives later via the payout.processed webhook
 * (or the reconciliation command).
 */
final class RazorpayXPayoutGateway implements PayoutGateway
{
    public function __construct(private readonly RazorpayClient $api) {}

    public function name(): string
    {
        return PayoutDriver::RazorpayX->value;
    }

    public function isReady(HostProfile $profile): bool
    {
        return $profile->razorpayx_fund_account_id !== null
            && (! config('payments.require_bank_validation') || $profile->bank_validated_at !== null);
    }

    public function afterCapture(EscrowTransaction $escrow): void
    {
        // Nothing to do: captured money settles into the admin account.
    }

    public function initiate(EscrowTransaction $escrow, string $idempotencyKey): PayoutResult
    {
        $profile = $escrow->host->hostProfile;

        if (! $profile || ! $this->isReady($profile)) {
            throw new EscrowException('Host has no verified payout destination.', 'PAYOUT_DESTINATION_MISSING', 409);
        }

        $mode = $this->modeFor($profile, $escrow->payableToHostMinor());

        $payout = $this->api->post('/payouts', [
            'account_number' => config('payments.razorpayx.account_number'),
            'fund_account_id' => $profile->razorpayx_fund_account_id,
            'amount' => $escrow->payableToHostMinor(),
            'currency' => $escrow->currency,
            'mode' => $mode,
            'purpose' => 'payout',
            'queue_if_low_balance' => (bool) config('payments.razorpayx.queue_if_low_balance'),
            'reference_id' => $escrow->reference,                     // ≤ 40 chars
            'narration' => 'UrbanBNB '.preg_replace('/[^A-Za-z0-9 ]/', '', $escrow->reference), // ≤ 30, alnum
            'notes' => [
                'escrow_reference' => $escrow->reference,
                'booking_reference' => $escrow->booking->reference,
                'platform_commission_minor' => (string) $escrow->platform_commission_minor,
            ],
        ], ['X-Payout-Idempotency' => $idempotencyKey]);

        return $this->map($payout, $profile);
    }

    public function fetch(EscrowTransaction $escrow): PayoutResult
    {
        return $this->map($this->api->get("/payouts/{$escrow->payout_reference}"), $escrow->host->hostProfile);
    }

    public function refundOptions(EscrowTransaction $escrow): array
    {
        return [];
    }

    public function supportsPartialRefund(): bool
    {
        return true;
    }

    /** Public so webhooks can map payout entities the same way. */
    public function map(array $payout, ?HostProfile $profile = null): PayoutResult
    {
        $status = (string) ($payout['status'] ?? '');

        return new PayoutResult(
            state: match ($status) {
                'processed' => PayoutResult::PROCESSED,
                'rejected', 'failed', 'reversed', 'cancelled' => PayoutResult::FAILED,
                default => PayoutResult::PROCESSING, // queued, pending, processing
            },
            reference: (string) $payout['id'],
            rawStatus: $status,
            utr: $payout['utr'] ?? null,
            mode: $payout['mode'] ?? null,
            destination: $payout['fund_account_id'] ?? $profile?->razorpayx_fund_account_id,
            destinationLabel: $profile ? self::label($profile) : null,
            failureReason: $payout['status_details']['description'] ?? $payout['failure_reason'] ?? null,
        );
    }

    public static function label(HostProfile $p): ?string
    {
        return $p->payout_method === 'vpa'
            ? $p->vpa_masked
            : trim(($p->bank_name ? strtok($p->bank_name, ' ') : 'Bank').' ****'.$p->bank_account_last4);
    }

    private function modeFor(HostProfile $profile, int $amountMinor): string
    {
        if ($profile->payout_method === 'vpa') {
            return 'UPI';
        }

        return $amountMinor <= (int) config('payments.razorpayx.imps_limit_minor') ? 'IMPS' : 'NEFT';
    }
}
