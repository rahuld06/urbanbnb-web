<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use App\Enums\PartnerStatus;
use App\Enums\ReferralStatus;
use App\Models\HostReferral;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Checks referral codes and ties a new host to whoever referred them. */
final class ReferralService
{
    public static function normalise(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * The owner of a usable code.
     *
     * @throws ReferralException when the code is unknown, inactive or the applicant's own
     */
    public function owner(string $code, ?User $applicant = null): User
    {
        $owner = User::query()->where('referral_code', self::normalise($code))->first();

        if ($owner === null || ! ($owner->isHost() || $owner->isPartner())) {
            throw new ReferralException('UNKNOWN_CODE', 'We do not recognise this referral code. Check it and try again.');
        }

        if ($owner->isPartner() && $owner->partner_status !== PartnerStatus::Approved) {
            throw $owner->partner_status === PartnerStatus::Suspended
                ? new ReferralException('PARTNER_SUSPENDED', 'This partner code has been suspended and cannot be used.')
                : new ReferralException('PARTNER_PENDING', 'This partner code is not active yet: the partner is still waiting for approval.');
        }

        if ($owner->isSuspended()) {
            throw new ReferralException('CODE_INACTIVE', 'This referral code is no longer active.');
        }

        if ($applicant !== null && $this->samePerson($owner, $applicant)) {
            throw new ReferralException('SELF_REFERRAL', 'You cannot use your own referral code.');
        }

        return $owner;
    }

    /**
     * Call inside the transaction that turns $host into a host: gives them their
     * own code and, when they entered someone else's, records the referral.
     */
    public function registerHost(User $host, ?string $code): void
    {
        ReferralCodes::ensure($host);

        if (blank($code)) {
            return;
        }

        try {
            $referrer = $this->owner($code, $host);
        } catch (ReferralException $e) {
            throw ValidationException::withMessages(['referral_code' => $e->getMessage()]);
        }

        $role = $referrer->isPartner() ? 'partner' : 'host';
        $terms = config("urbanbnb.referrals.{$role}");

        $host->forceFill(['referred_by_user_id' => $referrer->id])->save();
        HostReferral::query()->create([
            'referrer_id' => $referrer->id,
            'referred_host_id' => $host->id,
            'referrer_role' => $role,
            'referral_code_used' => self::normalise($code),
            'status' => ReferralStatus::Pending,
            'reward_type' => $terms['reward_type'],
            'reward_amount' => \App\Support\Settings::get($role.'_reward_inr'),
        ]);
    }

    private function samePerson(User $a, User $b): bool
    {
        // The last ten digits, so +91 98765 43210 and 09876543210 are the same number.
        $phone = fn (User $u) => substr(preg_replace('/\D/', '', (string) $u->phone), -10);

        return $a->id === $b->id
            || Str::lower((string) $a->email) === Str::lower((string) $b->email)
            || ($phone($a) !== '' && $phone($a) === $phone($b));
    }
}
