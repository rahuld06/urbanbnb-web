<?php

declare(strict_types=1);

namespace App\Services\Deposits;

use App\Enums\EscrowStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\User;
use App\Notifications\DepositClaimed;
use App\Notifications\DepositReturned;
use App\Services\Escrow\EscrowService;
use Illuminate\Support\Facades\Log;

/**
 * The security deposit's life after the guest has paid it.
 *
 *   held ──(no claim by the deadline)──────────────▶ returned
 *   held ──(host claims within the window)─▶ claimed ──(admin decides)──▶ settled
 *
 * The deposit is part of the same payment as the stay but is never in the
 * host's payout. Returning it is a refund against that payment. If the host
 * wins some or all of a claim, the awarded amount stays with the platform and
 * is flagged for an admin to send to the host (it cannot ride the normal payout,
 * which has already gone out by then). Nothing is paid to a host automatically.
 */
final class DepositService
{
    public function __construct(private readonly EscrowService $escrow) {}

    /** The moment the host can no longer claim and the deposit goes back. */
    public function claimDeadline(Booking $booking): \Carbon\CarbonInterface
    {
        return $booking->check_out_date
            ->copy()
            ->setTimeFromTimeString((string) ($booking->listing?->check_out_time ?? '11:00'))
            ->addHours((int) config('cancellation.deposit_claim_window_hours'));
    }

    public function canClaim(Booking $booking, User $host): bool
    {
        $e = $booking->escrowTransaction;

        return $e !== null
            && $host->id === $booking->host_id
            && $e->deposit_status === 'held'
            && $booking->check_in_date->isPast()
            && now()->lt($this->claimDeadline($booking));
    }

    /** Host reports damage. Stops the automatic return until an admin decides. */
    public function claim(Booking $booking, User $host, int $amountMinor, string $reason): EscrowTransaction
    {
        $e = $booking->escrowTransaction;

        if (! $this->canClaim($booking, $host)) {
            throw new EscrowException('A claim can only be made during the stay or in the '
                .config('cancellation.deposit_claim_window_hours').' hours after check-out.', 'DEPOSIT_CLAIM_CLOSED', 409);
        }
        if ($amountMinor < 100 || $amountMinor > $e->deposit_minor) {
            throw new EscrowException('The claim must be between ₹1 and the deposit of ₹'
                .number_format($e->deposit_minor / 100).'.', 'DEPOSIT_CLAIM_INVALID', 422);
        }
        if (mb_strlen(trim($reason)) < 20) {
            throw new EscrowException('Describe what was damaged, in at least a sentence.', 'DEPOSIT_CLAIM_INVALID', 422);
        }

        $e = $this->escrow->recordDeposit($e, [
            'deposit_status' => 'claimed',
            'deposit_claim_minor' => $amountMinor,
            'deposit_claim_reason' => mb_substr(trim($reason), 0, 1000),
            'deposit_claimed_at' => now(),
        ], 'deposit_claimed', $amountMinor, mb_substr($reason, 0, 250), $host);

        $booking->customer->notify(new DepositClaimed($booking, $amountMinor));

        return $e;
    }

    /** Admin decision on a claim: $awardMinor to the host, the rest back to the guest. */
    public function resolve(EscrowTransaction $e, User $admin, int $awardMinor, string $note): EscrowTransaction
    {
        if ($e->deposit_status !== 'claimed') {
            throw new EscrowException('There is no open deposit claim on this booking.', 'DEPOSIT_NO_CLAIM', 409);
        }
        if ($awardMinor < 0 || $awardMinor > $e->deposit_claim_minor) {
            throw new EscrowException('The award cannot be more than the host claimed.', 'DEPOSIT_AWARD_INVALID', 422);
        }

        $back = $e->deposit_minor - $awardMinor;

        // Money first: if the refund fails nothing has been recorded as settled.
        if ($back > 0) {
            $e = $this->escrow->refundAside($e, $back, 'deposit_returned',
                'security_deposit_returned', $admin);
        }

        if ($back > 0) {
            $e->booking->customer->notify(new DepositReturned($e->booking, $back));
        }

        return $this->escrow->recordDeposit($e, [
            'deposit_status' => 'settled',
            'deposit_returned_minor' => $back,
            'deposit_awarded_minor' => $awardMinor,
            'deposit_settled_at' => now(),
        ], 'deposit_settled', $awardMinor, $note, $admin);
    }

    /** Returns one held deposit in full. Safe to call twice. */
    public function returnHeld(EscrowTransaction $e, ?User $actor = null, string $why = 'security_deposit_returned'): EscrowTransaction
    {
        $e->refresh();

        if ($e->deposit_status !== 'held' || $e->deposit_minor < 1) {
            return $e;
        }

        $e = $this->escrow->refundAside($e, $e->deposit_minor, 'deposit_returned', $why, $actor);
        $e->booking->customer->notify(new DepositReturned($e->booking, $e->deposit_minor));

        return $this->escrow->recordDeposit($e, [
            'deposit_status' => 'returned',
            'deposit_returned_minor' => $e->deposit_minor,
            'deposit_settled_at' => now(),
        ], 'deposit_settled', $e->deposit_minor, $why, $actor);
    }

    /**
     * The scheduled sweep. Returns every deposit whose claim window has closed
     * with no claim. Anything that fails is logged and retried next run.
     *
     * @return array{returned: int, failed: int}
     */
    public function returnDue(): array
    {
        $returned = $failed = 0;

        EscrowTransaction::query()
            ->where('deposit_status', 'held')
            ->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost])
            ->whereHas('booking', fn ($q) => $q->where('check_out_date', '<=', now()->subHours(
                (int) config('cancellation.deposit_claim_window_hours'))->toDateString()))
            ->with('booking.listing')
            ->each(function (EscrowTransaction $e) use (&$returned, &$failed) {
                if (now()->lt($this->claimDeadline($e->booking))) {
                    return;
                }

                try {
                    $this->returnHeld($e);
                    $returned++;
                } catch (\Throwable $ex) {
                    $failed++;
                    Log::channel('escrow')->error('deposit.return_failed', ['escrow' => $e->reference, 'error' => $ex->getMessage()]);
                }
            });

        return compact('returned', 'failed');
    }
}
