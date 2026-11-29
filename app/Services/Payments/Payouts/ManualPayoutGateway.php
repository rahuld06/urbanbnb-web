<?php

declare(strict_types=1);

namespace App\Services\Payments\Payouts;

use App\Contracts\Payments\PayoutGateway;
use App\Enums\PayoutDriver;
use App\Models\EscrowTransaction;
use App\Models\HostProfile;
use App\Services\Payments\Data\PayoutResult;

/**
 * PAYOUT_DRIVER=manual. Guest payments settle into the company bank account
 * (normal Razorpay settlement). When a payout is due, it moves to "To pay";
 * an admin transfers the money from the company bank and records the UTR with
 * "Mark as paid" in Admin → Payouts. Nothing here calls a bank or Razorpay.
 *
 * A host is payable once an admin has checked their bank/UPI details
 * (bank_validated_at), since there is no automatic ₹1 check in this mode.
 */
final class ManualPayoutGateway implements PayoutGateway
{
    public const AWAITING = 'awaiting_manual_transfer';

    public const PAID = 'paid_manually';

    public function name(): string
    {
        return PayoutDriver::Manual->value;
    }

    public function isReady(HostProfile $profile): bool
    {
        $hasDetails = match ($profile->payout_method) {
            'bank_account' => filled($profile->bank_account_number_encrypted) && filled($profile->bank_ifsc),
            'vpa' => filled($profile->vpa_encrypted),
            default => false,
        };

        return $hasDetails && $profile->bank_validated_at !== null;
    }

    public function afterCapture(EscrowTransaction $escrow): void
    {
        // Nothing: captured money settles into the company account.
    }

    public function initiate(EscrowTransaction $escrow, string $idempotencyKey): PayoutResult
    {
        // The same key for the same attempt, so a retried release never creates a second "to pay".
        return new PayoutResult(
            state: PayoutResult::PROCESSING,
            reference: 'manual-'.$escrow->reference.'-'.$escrow->payout_attempt,
            rawStatus: self::AWAITING,
            mode: 'manual',
            destination: $escrow->host?->hostProfile ? self::label($escrow->host->hostProfile) : null,
            destinationLabel: 'Manual bank transfer',
        );
    }

    public function fetch(EscrowTransaction $escrow): PayoutResult
    {
        return new PayoutResult(
            state: $escrow->payout_status === self::PAID ? PayoutResult::PROCESSED : PayoutResult::PROCESSING,
            reference: (string) $escrow->payout_reference,
            rawStatus: $escrow->payout_status,
            utr: $escrow->payout_utr,
            mode: 'manual',
        );
    }

    public function refundOptions(EscrowTransaction $escrow): array
    {
        return [];
    }

    /** The money is in the company account, so any split is possible. */
    public function supportsPartialRefund(): bool
    {
        return true;
    }

    /** "SBI ••9012" or "UPI na••@okicici", for lists. */
    public static function label(HostProfile $profile): string
    {
        return $profile->payout_method === 'vpa'
            ? 'UPI '.($profile->vpa_masked ?? '')
            : trim(($profile->onboarding['bank_name'] ?? $profile->bank_name ?? 'Bank').' ••'.$profile->bank_account_last4);
    }

    /**
     * Full details for the admin making the transfer. Decrypted only here, and
     * every look is written to the audit log by the caller.
     *
     * @return array<string, string>
     */
    public static function transferDetails(HostProfile $profile): array
    {
        if ($profile->payout_method === 'vpa') {
            return [
                'Pay to' => $profile->bank_account_holder ?? '—',
                'UPI ID' => (string) $profile->vpa_encrypted,
            ];
        }

        return [
            'Account holder' => $profile->bank_account_holder ?? '—',
            'Bank' => $profile->onboarding['bank_name'] ?? $profile->bank_name ?? '—',
            'Account number' => (string) $profile->bank_account_number_encrypted,
            'IFSC' => (string) $profile->bank_ifsc,
        ];
    }
}
