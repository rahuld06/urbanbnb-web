<?php

declare(strict_types=1);

namespace App\Services\Disputes;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Exceptions\EscrowException;
use App\Models\Dispute;
use App\Models\User;
use App\Services\Escrow\EscrowService;
use Illuminate\Support\Facades\DB;

/**
 * Closing a dispute always does two things together: record the decision and
 * move the money. Both happen in one transaction so a case can never be marked
 * resolved while the funds stay frozen.
 */
final class DisputeResolutionService
{
    public function __construct(private readonly EscrowService $escrow) {}

    public function takeCase(Dispute $dispute, User $admin): Dispute
    {
        $this->assertOpen($dispute);

        $dispute->forceFill(['status' => DisputeStatus::UnderReview, 'resolved_by' => $admin->id])->save();

        return $dispute;
    }

    /** Host was right: unfreeze, and the normal payout clock resumes. */
    public function resolveForHost(Dispute $dispute, User $admin, string $notes): Dispute
    {
        $this->assertOpen($dispute);
        $tx = $dispute->escrowTransaction;

        return DB::transaction(function () use ($dispute, $admin, $notes, $tx) {
            if ($tx->status === EscrowStatus::Disputed) {
                $this->escrow->unfreeze($tx, $admin, "Dispute {$dispute->reference}: {$notes}");
            }

            return $this->close($dispute, DisputeStatus::ResolvedForHost, $admin, $notes, 0);
        });
    }

    /** Guest was right: refund everything and close the booking out. */
    public function resolveForGuest(Dispute $dispute, User $admin, string $notes): Dispute
    {
        $this->assertOpen($dispute);
        $tx = $dispute->escrowTransaction;

        return DB::transaction(function () use ($dispute, $admin, $notes, $tx) {
            $this->escrow->refund($tx, "Dispute {$dispute->reference}: {$notes}", $admin);

            return $this->close($dispute, DisputeStatus::ResolvedForGuest, $admin, $notes, $tx->gross_amount_minor);
        });
    }

    /** Somewhere in between: refund part to the guest, pay the host the rest. */
    public function resolveSplit(Dispute $dispute, User $admin, int $refundMinor, string $notes): Dispute
    {
        $this->assertOpen($dispute);
        $tx = $dispute->escrowTransaction;

        return DB::transaction(function () use ($dispute, $admin, $refundMinor, $notes, $tx) {
            $this->escrow->refundPartial($tx, $refundMinor, "Dispute {$dispute->reference}: {$notes}", $admin);

            if ($tx->refresh()->status === EscrowStatus::Disputed) {
                $this->escrow->unfreeze($tx, $admin, "Dispute {$dispute->reference} settled in part");
            }

            return $this->close($dispute, DisputeStatus::ResolvedForGuest, $admin, $notes, $refundMinor);
        });
    }

    public function withdraw(Dispute $dispute, User $admin, string $notes): Dispute
    {
        $this->assertOpen($dispute);
        $tx = $dispute->escrowTransaction;

        return DB::transaction(function () use ($dispute, $admin, $notes, $tx) {
            if ($tx->status === EscrowStatus::Disputed) {
                $this->escrow->unfreeze($tx, $admin, "Dispute {$dispute->reference} withdrawn");
            }

            return $this->close($dispute, DisputeStatus::Withdrawn, $admin, $notes, 0);
        });
    }

    private function close(Dispute $dispute, DisputeStatus $status, User $admin, string $notes, int $refundMinor): Dispute
    {
        $dispute->forceFill([
            'status' => $status,
            'resolution_notes' => $notes,
            'refund_amount_minor' => $refundMinor,
            'resolved_by' => $admin->id,
            'resolved_at' => now(),
        ])->save();

        return $dispute;
    }

    private function assertOpen(Dispute $dispute): void
    {
        if (! $dispute->status->isOpen()) {
            throw new EscrowException('This dispute is already closed.', 'DISPUTE_CLOSED', 409);
        }
    }
}
