<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Referrals\ReferralException;
use App\Services\Referrals\ReferralService;
use App\Services\Referrals\ReferralSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Referral codes: the live check while a host signs up, and a host's own referrals. */
class ReferralController extends Controller
{
    /** Public. When someone is signed in (app token or website session) their own code is refused too. */
    public function validateCode(Request $request, string $code, ReferralService $referrals): JsonResponse
    {
        try {
            $owner = $referrals->owner($code, $request->user('sanctum'));
        } catch (ReferralException $e) {
            return response()->json(['valid' => false, 'code' => $e->reason, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'valid' => true,
            'referral_code' => $owner->referral_code,
            'referrer_role' => $owner->isPartner() ? 'partner' : 'host',
            'message' => 'Referral code applied.',
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(ReferralSummary::for($request->user()));
    }
}
