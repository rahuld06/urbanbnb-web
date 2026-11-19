<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\HostStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks listing creation/management until an admin has approved the host profile.
 *
 * Usage:  ->middleware('host.approved')           // profile must be approved
 *         ->middleware('host.approved:payouts')   // …and a verified payout account is required
 */
class EnsureHostApproved
{
    public function handle(Request $request, Closure $next, ?string $requirement = null): Response
    {
        $user = $request->user();
        $profile = $user?->hostProfile;

        if ($user === null || ! $user->isHost() || $profile === null) {
            return $this->deny('HOST_PROFILE_REQUIRED', 'A host profile is required for this action.');
        }

        if ($profile->status !== HostStatus::Approved) {
            return $this->deny(
                'HOST_NOT_APPROVED',
                'Your host profile must be approved before you can manage listings.',
                ['host_status' => $profile->status->value],
            );
        }

        if ($requirement === 'payouts' && ! $profile->canReceivePayouts()) {
            return $this->deny(
                'PAYOUTS_NOT_ENABLED',
                'Add and verify your payout bank account before publishing listings.',
                ['payout_driver' => config('payments.payout_driver')],
            );
        }

        return $next($request);
    }

    /** Stable machine-readable codes so the Flutter client can route to the right screen. */
    private function deny(string $code, string $message, array $extra = []): Response
    {
        return response()->json(['code' => $code, 'message' => $message, ...$extra], Response::HTTP_FORBIDDEN);
    }
}
