<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use App\Enums\PartnerStatus;
use App\Enums\ReferralStatus;
use App\Models\HostReferral;
use App\Models\User;
use App\Support\Settings;

/** What a host or partner sees about their referrals: same data for the website and the app. */
final class ReferralSummary
{
    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        // A partner's code stays out of sight until it works.
        $active = ! $user->isPartner() || $user->partner_status === PartnerStatus::Approved;
        $code = $active ? ReferralCodes::ensure($user) : null;

        $referrals = $user->hostReferrals()->with(['referredHost:id,name,deleted_at', 'ledgerEntry'])->latest('id')->get();
        $earned = $referrals->pluck('ledgerEntry')->filter();

        return [
            'code' => $code,
            'share_url' => $code ? url('/host').'?ref='.$code : null,
            'reward_inr' => (float) Settings::get($user->isPartner() ? 'partner_reward_inr' : 'host_reward_inr'),
            'counts' => [
                // "Qualified" is waiting for our team, so it is still pending to them.
                'pending' => $referrals->whereIn('status', [ReferralStatus::Pending, ReferralStatus::Qualified])->count(),
                'rewarded' => $referrals->where('status', ReferralStatus::Rewarded)->count(),
            ],
            'total_earned_inr' => (float) $earned->sum('amount'),
            'paid_inr' => (float) $earned->whereNotNull('paid_at')->sum('amount'),
            'balance_inr' => (float) $earned->whereNull('paid_at')->sum('amount'),
            'referrals' => $referrals->map(fn (HostReferral $r) => [
                'host' => self::mask((string) $r->referredHost->name),
                'status' => $r->status === ReferralStatus::Qualified ? 'pending' : $r->status->value,
                'reward_inr' => (float) $r->reward_amount,
                'joined_at' => $r->created_at->toIso8601String(),
                'paid_at' => $r->ledgerEntry?->paid_at?->toIso8601String(),
                'payout_reference' => $r->ledgerEntry?->payout_reference,
            ])->all(),
        ];
    }

    /** "Daphi Lyngdoh" → "D**** L****": enough to recognise, not to identify. */
    public static function mask(string $name): string
    {
        return collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $part) => mb_substr($part, 0, 1).'****')->implode(' ') ?: '****';
    }
}
