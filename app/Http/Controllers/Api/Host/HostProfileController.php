<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\HostProfile;
use App\Services\Referrals\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HostProfileController extends Controller
{
    /**
     * Customer applies to host. The user becomes role=host with a PENDING profile,
     * which unlocks the host scope but not listing management (see host.approved).
     * The client must log in again to receive a token that carries the `host` ability.
     */
    public function apply(Request $request, ReferralService $referrals): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hostProfile !== null, 409, 'You have already applied.');
        abort_if($user->isPartner(), 409, 'This is a freelancer partner account. Use a different account to host.');

        // Guests and our team need a number for every host. Phone sign-ups already
        // have one; Google and email sign-ups give it here. Same rule as the website.
        if ($request->filled('phone')) {
            $phone = preg_replace('/[\s\-()]/', '', (string) $request->input('phone'));
            $request->merge(['phone' => str_starts_with($phone, '+') ? $phone : '+91'.ltrim($phone, '0')]);
        }

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120', new \App\Rules\NoContactDetails],
            'bio' => ['nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
            'gstin' => ['nullable', 'string', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', 'unique:host_profiles,gstin'],
            'phone' => [$user->phone ? 'nullable' : 'required', 'regex:/^\+91[6-9]\d{9}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'referral_code' => ['nullable', 'string', 'max:20'],
        ], [
            'phone.required' => 'Add your mobile number so guests and our team can reach you.',
            'phone.regex' => 'Enter a 10-digit Indian mobile number; we add +91.',
            'phone.unique' => 'This number is already used by another UrbanBnB account.',
        ]);

        $phone = $data['phone'] ?? null;
        $code = $data['referral_code'] ?? null;
        unset($data['phone'], $data['referral_code']);

        DB::transaction(function () use ($user, $data, $phone, $code, $referrals) {
            $user->hostProfile()->create($data); // status defaults to pending_review
            $user->forceFill(['role' => UserRole::Host]);
            if ($phone !== null && $phone !== $user->phone) {
                // A new number is unverified until the host confirms it by SMS.
                $user->forceFill(['phone' => $phone, 'is_phone_verified' => false]);
            }
            $user->save();
            $referrals->registerHost($user, $code);
        });

        return response()->json([
            'status' => HostStatus::PendingReview->value,
            'reauthenticate' => true,
        ], 201);
    }

    public function show(Request $request): JsonResponse
    {
        /** @var HostProfile $p */
        $p = $request->user()->hostProfile()->firstOrFail();

        return response()->json([
            'status' => $p->status->value,
            'display_name' => $p->display_name,
            'bio' => $p->bio,
            'rejection_reason' => $p->rejection_reason,
            'phone' => $request->user()->phone,
            'trust_score' => (float) $p->trust_score,
            'superhost_tier' => $p->superhost_tier,
            'credentials' => [
                'identity' => $request->user()->is_identity_verified,
                'pan' => $request->user()->is_pan_verified,
                'aadhaar' => $request->user()->is_aadhaar_verified,
                'property_docs' => $p->is_property_docs_verified,
                'bank_mandate' => $p->is_bank_mandate_verified,
                'gstin' => $p->is_gstin_verified,
            ],
            'stripe' => [
                'connected' => $p->stripe_account_id !== null,
                'details_submitted' => $p->stripe_details_submitted,
                'payouts_enabled' => $p->stripe_payouts_enabled,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:120', new \App\Rules\NoContactDetails],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
        ]);
        $request->user()->hostProfile()->firstOrFail()->update($data);

        return $this->show($request);
    }
}
