<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Partner;

use App\Http\Controllers\Controller;
use App\Http\Requests\PartnerRegistrationRequest;
use App\Services\Auth\FirebaseTokenException;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Services\Partners\PartnerService;
use App\Services\Referrals\ReferralSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Freelancer partners in the host app. */
class PartnerController extends Controller
{
    public function register(PartnerRegistrationRequest $request, FirebaseTokenVerifier $verifier, PartnerService $partners): JsonResponse
    {
        $data = $request->validated();

        try {
            $phone = filled($data['id_token'] ?? null) ? $verifier->verify($data['id_token']) : null;
        } catch (FirebaseTokenException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->reason],
                $e->reason === 'NOT_CONFIGURED' ? 503 : 422);
        }

        $user = $partners->register($data, $request->user('sanctum'), $phone);

        // A new token: any older one was issued without the partner ability.
        $token = $user->createToken($data['device_name'] ?? 'app', $user->role->tokenAbilities(), now()->addDays(30));

        return response()->json([
            'message' => 'Your partner account is under review.',
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'role' => $user->role->value,
            'abilities' => $user->role->tokenAbilities(),
            'partner_status' => $user->partner_status->value,
        ], 201);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'status' => $user->partner_status->value,
            'status_label' => $user->partner_status->label(),
            'service_area' => $user->service_area,
            'payout_account' => $user->partnerProfile?->payoutLabel(),
        ] + ReferralSummary::for($user));
    }
}
