<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use Illuminate\Http\Request;

/** Remembers ?ref=CODE in the session from the first click until the host finishes signing up. */
final class ReferralLink
{
    private const KEY = 'host_referral_code';

    public static function remember(Request $request): void
    {
        $ref = $request->query('ref');
        $code = is_string($ref) ? ReferralService::normalise($ref) : '';

        if (preg_match('/^[A-Z0-9]{6,16}$/', $code)) {
            $request->session()->put(self::KEY, $code);
        }
    }

    public static function current(Request $request): ?string
    {
        return $request->session()->get(self::KEY);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
