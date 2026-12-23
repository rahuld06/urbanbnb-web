<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Partner;

use App\Http\Controllers\Controller;
use App\Http\Requests\PartnerRegistrationRequest;
use App\Services\Partners\PartnerService;
use App\Services\Referrals\ReferralSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /partner: freelancer partners sign up here, then follow their referrals and payouts. */
class PartnerController extends Controller
{
    /** Three steps on one address: prove the number by SMS, fill in the form, dashboard. */
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user?->isPartner()) {
            return redirect()->route('partner.dashboard');
        }
        if ($user === null) {
            // Whichever way they sign in, bring them back here.
            $request->session()->put('url.intended', route('partner.show'));
        }

        return view('partner.show', [
            'user' => $user,
            'phoneVerified' => $user !== null && filled($user->phone) && $user->is_phone_verified,
            'reward' => (float) config('urbanbnb.referrals.partner.reward_inr'),
        ]);
    }

    public function store(PartnerRegistrationRequest $request, PartnerService $partners): RedirectResponse
    {
        $partners->register($request->validated(), $request->user(), null);

        return redirect()->route('partner.dashboard')
            ->with('status', 'Thank you. Your partner account is under review; we will email you.');
    }

    public function dashboard(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->isPartner()) {
            return redirect()->route('partner.show');
        }

        return view('partner.dashboard', [
            'user' => $user,
            'payoutLabel' => $user->partnerProfile?->payoutLabel(),
            'summary' => ReferralSummary::for($user),
        ]);
    }
}
