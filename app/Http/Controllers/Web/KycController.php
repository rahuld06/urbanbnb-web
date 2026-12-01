<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Kyc\GuestKyc;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /account/kyc: the guest's ID (once, before the first booking) and contact details. */
class KycController extends Controller
{
    public function show(Request $request): View
    {
        return view('account.kyc', ['kyc' => GuestKyc::present($request->user()), 'user' => $request->user()]);
    }

    public function store(Request $request, GuestKyc $kyc): RedirectResponse
    {
        $data = $request->validate(GuestKyc::rules($request->user()), GuestKyc::messages());
        $kyc->submit($request->user(), $data, $request->file('document'));

        // Back to the stay they were booking, if any.
        return redirect()->to(session()->pull('kyc.return', route('trips')))
            ->with('status', 'Thanks! Your ID is submitted. You can book now; we check it within a day.');
    }
}
