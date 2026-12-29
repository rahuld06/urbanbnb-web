<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Services\Referrals\ReferralLink;
use App\Support\Company;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /host: the public page for people thinking about hosting.
 *
 * Two kinds of visitor skip it and go straight to the host desk:
 *  - the Android host app, whose start URL is baked into the APK as
 *    /host?source=app (see config/apps.php), so it keeps opening the desk
 *    without a new build;
 *  - people who already host, so old /host links and bookmarks still work.
 */
class HostLandingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        ReferralLink::remember($request);   // /host?ref=CODE, kept until they finish signing up

        if ($request->query('source') === 'app') {
            return redirect()->route('host.dashboard', ['source' => 'app']);
        }

        if ($user !== null && $user->isHost()) {
            return redirect()->route('host.dashboard');
        }

        if ($user !== null && $user->isPartner()) {
            return redirect()->route('partner.dashboard');
        }

        $dashboard = route('host.dashboard', absolute: false);

        return view('host.landing', [
            // Signed in: straight to the desk (which sends newcomers to the
            // short application form). Signed out: sign in first, then the desk.
            'startUrl' => $user !== null ? route('host.dashboard') : route('login', ['redirect' => $dashboard]),
            'signUpUrl' => $user !== null ? null : route('register', ['redirect' => $dashboard]),
            'commissionPercent' => \App\Support\Settings::get('commission_rate_bps') / 100,
            'payoutWhen' => \App\Support\PayoutTiming::afterShort(), // "24 hours after check-out"
            'support' => ['email' => Company::hostEmail()] + Company::support(),
            'referralCode' => ReferralLink::current($request),
            'whatsappLink' => Company::whatsappLink(),
        ]);
    }
}
