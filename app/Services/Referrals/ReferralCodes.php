<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/** Gives a host or partner their permanent code: UBNB8X4K, PART9K2A. */
final class ReferralCodes
{
    /** No 0/O or 1/I/L: codes get read out over the phone. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function ensure(User $user): string
    {
        if ($user->referral_code !== null) {
            return $user->referral_code;
        }

        $prefix = (string) config('urbanbnb.referrals.'.($user->isPartner() ? 'partner' : 'host').'.code_prefix');

        for ($try = 0; $try < 20; $try++) {
            $code = $prefix;
            for ($i = 0; $i < 4; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            try {
                // Only fills an empty code, so two requests at once cannot replace one another's.
                User::query()->whereKey($user->id)->whereNull('referral_code')->update(['referral_code' => $code]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $user->referral_code = User::query()->whereKey($user->id)->value('referral_code');
            $user->syncOriginalAttribute('referral_code');

            return $user->referral_code;
        }

        throw new RuntimeException('Could not find a free referral code.');
    }
}
