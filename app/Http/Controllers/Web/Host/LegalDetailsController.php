<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Services\Host\HostLegalDetails;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The host's tax and legal details on the website (same rules as the app). */
class LegalDetailsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('host.legal-details', [
            'd' => HostLegalDetails::present($request->user()->hostProfile()->firstOrFail()),
        ]);
    }

    public function update(Request $request, HostLegalDetails $details): RedirectResponse
    {
        $details->save($request->user()->hostProfile()->firstOrFail(), $request->all(), $request->ip());

        return redirect()->route('host.verification')->with('status', 'Tax and legal details saved.');
    }
}
