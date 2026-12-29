<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\HostOnboardingRequest;
use App\Services\Host\HostOnboarding;
use App\Services\Referrals\ReferralLink;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /become-a-host: the six-step onboarding application, and the thank-you page.
 * Replaces the old one-box application; the route names are unchanged so every
 * existing "Become a host" link keeps working.
 */
class HostOnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()->hostProfile) {
            return redirect()->route('host.pending');
        }
        if ($request->user()->isPartner()) {
            return redirect()->route('partner.dashboard');
        }
        ReferralLink::remember($request);

        return view('host.onboarding', [
            'user' => $request->user(),
            'referralCode' => ReferralLink::current($request),
            'relationships' => HostOnboardingRequest::RELATIONSHIPS,
            'propertyTypes' => collect(HostOnboardingRequest::PROPERTY_TYPES)->map(fn ($t) => $t[0])->all(),
            'states' => HostOnboardingRequest::STATES,
            'amenities' => collect(HostOnboardingRequest::AMENITIES)
                ->mapWithKeys(fn ($key) => [$key => config("listings.amenities.{$key}", $key)])->all(),
            'minPhotos' => Settings::get('signup_min_photos'),
            'commissionPercent' => rtrim(rtrim(number_format(Settings::get('commission_rate_bps') / 100, 2), '0'), '.'),
            'payoutHours' => Settings::get('release_delay_hours'),
            'payoutAfter' => Settings::text('release_after') === 'check_in' ? 'guest check-in' : 'guest check-out',
            'routeOnly' => HostOnboardingRequest::routePayouts(),
        ]);
    }

    public function store(HostOnboardingRequest $request, HostOnboarding $onboarding): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $data = $request->validated();

        $result = $onboarding->submit(
            $request->user(),
            $data,
            $request->file('photos', []),
            $request->file('id_document'),
            $request->file('ownership_document'),
            $request->ip(),
        );
        ReferralLink::forget($request);

        // Same rule as "Send for review" on the listings page: photos and a
        // verified payout account first. Otherwise it waits as a draft.
        $listing = $result['listing'];
        $photosNeeded = max(0, Settings::get('min_listing_photos') - $listing->photos()->count());
        if ($photosNeeded === 0 && $result['profile']->canReceivePayouts()) {
            $listing->forceFill(['status' => ListingStatus::PendingApproval, 'submitted_at' => now()])->save();
        }

        session()->flash('onboarding', [
            'listing_title' => $listing->title,
            'listing_submitted' => $listing->status === ListingStatus::PendingApproval,
            'photos_needed' => $photosNeeded,
            'payout_ok' => $result['payout']['ok'],
            'payout_message' => $result['payout']['message'],
            'location_approximate' => $result['location_approximate'],
        ]);

        // The form submits in the background (so files survive a validation
        // error) and expects JSON; a plain form post gets a normal redirect.
        if ($request->expectsJson()) {
            return response()->json(['redirect' => route('host.onboarding.thanks')]);
        }

        return redirect()->route('host.onboarding.thanks');
    }

    public function thanks(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hostProfile) {
            return redirect()->route('host.apply.form');
        }

        return view('host.onboarding-thanks', ['summary' => session('onboarding')]);
    }
}
