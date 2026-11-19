<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\HostProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HostProfileController extends Controller
{
    /**
     * Customer applies to host. The user becomes role=host with a PENDING profile,
     * which unlocks the host scope but not listing management (see host.approved).
     * The client must log in again to receive a token that carries the `host` ability.
     */
    public function apply(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hostProfile !== null, 409, 'You have already applied.');

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'gstin' => ['nullable', 'string', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', 'unique:host_profiles,gstin'],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->hostProfile()->create($data); // status defaults to pending_review
            $user->forceFill(['role' => UserRole::Host])->save();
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
            'display_name' => ['sometimes', 'string', 'max:120'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $request->user()->hostProfile()->firstOrFail()->update($data);

        return $this->show($request);
    }
}
