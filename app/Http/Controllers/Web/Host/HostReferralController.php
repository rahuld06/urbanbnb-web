<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Services\Referrals\ReferralSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Refer a host" in the host desk. */
class HostReferralController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()->isHost()) {
            return redirect()->route('host.apply.form');
        }

        return view('host.referrals', ['summary' => ReferralSummary::for($request->user())]);
    }
}
