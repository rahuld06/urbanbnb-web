<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use App\Enums\HostStatus;
use App\Enums\ListingStatus;
use App\Enums\PartnerStatus;
use App\Enums\ReferralStatus;
use App\Models\HostReferral;
use App\Models\RewardLedgerEntry;
use App\Models\User;
use App\Notifications\ReferralRewarded;
use App\Support\Audit;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Turns a pending referral into money, exactly once.
 *
 * Every change locks the referral row first and re-reads its status, and the
 * ledger has a unique key per referral, so two approvals at the same moment (or
 * the same one twice) can never pay twice.
 */
final class ReferralRewards
{
    /** Called whenever a host's KYC or one of their listings is approved. */
    public function evaluate(int $hostId): void
    {
        DB::transaction(function () use ($hostId) {
            $referral = HostReferral::query()->where('referred_host_id', $hostId)->lockForUpdate()->first();

            if ($referral === null || $referral->status !== ReferralStatus::Pending || ! $this->hostQualifies($hostId)) {
                return;
            }

            $referrer = $referral->referrer;
            if ($referrer->trashed() || $referrer->isSuspended()
                || ($referral->referrer_role === 'partner' && $referrer->partner_status !== PartnerStatus::Approved)) {
                // Earned, but the referrer is in trouble: a person decides.
                $referral->update(['status' => ReferralStatus::Qualified, 'qualified_at' => now()]);

                return;
            }

            $this->credit($referral);
        });
    }

    /** An admin decides a held or rejected referral was earned after all. */
    public function approve(HostReferral $referral): void
    {
        DB::transaction(function () use ($referral) {
            $row = HostReferral::query()->lockForUpdate()->findOrFail($referral->id);
            if ($row->status === ReferralStatus::Rewarded) {
                throw new DomainException('This referral was already rewarded.');
            }
            if (! $this->hostQualifies($row->referred_host_id)) {
                throw new DomainException('The referred host is not verified with an approved listing yet.');
            }
            $old = $row->status->value;
            $this->credit($row);
            Audit::record('referral.approved', $row, label: $row->referral_code_used, old: ['status' => $old], new: ['status' => 'rewarded']);
        });
    }

    public function reject(HostReferral $referral, string $reason): void
    {
        DB::transaction(function () use ($referral, $reason) {
            $row = HostReferral::query()->lockForUpdate()->findOrFail($referral->id);
            if (! in_array($row->status, [ReferralStatus::Pending, ReferralStatus::Qualified], true)) {
                throw new DomainException('This referral was already decided.');
            }
            $old = $row->status->value;
            $row->update(['status' => ReferralStatus::Rejected]);
            Audit::record('referral.rejected', $row, label: $row->referral_code_used, old: ['status' => $old],
                new: ['status' => 'rejected'], reason: $reason);
        });
    }

    /** The transfer was made (bank app or RazorpayX dashboard): close the ledger entry with its reference. */
    public function markPaid(HostReferral $referral, string $reference): void
    {
        DB::transaction(function () use ($referral, $reference) {
            $entry = RewardLedgerEntry::query()->where('host_referral_id', $referral->id)->lockForUpdate()->firstOrFail();
            if ($entry->paid_at !== null) {
                throw new DomainException('This reward was already marked as paid.');
            }
            $entry->update(['paid_at' => now(), 'payout_reference' => trim($reference)]);
            Audit::record('referral.paid', $referral, label: $referral->referral_code_used, new: ['reference' => trim($reference), 'amount' => $entry->amount]);
        });
    }

    private function hostQualifies(int $hostId): bool
    {
        $host = User::query()->with('hostProfile')->find($hostId);

        // An admin can only approve a host profile once every KYC document has passed.
        return $host?->hostProfile?->status === HostStatus::Approved
            && $host->listings()->where('status', ListingStatus::Approved)->exists();
    }

    /** The caller holds the row lock. */
    private function credit(HostReferral $referral): void
    {
        RewardLedgerEntry::query()->create([
            'user_id' => $referral->referrer_id,
            'host_referral_id' => $referral->id,
            'reward_type' => $referral->reward_type,
            'amount' => $referral->reward_amount,
        ]);

        $referral->update([
            'status' => ReferralStatus::Rewarded,
            'qualified_at' => $referral->qualified_at ?? now(),
            'rewarded_at' => now(),
        ]);

        // After the commit, and never able to undo it.
        DB::afterCommit(fn () => rescue(fn () => $referral->referrer->notify(new ReferralRewarded($referral))));
    }
}
