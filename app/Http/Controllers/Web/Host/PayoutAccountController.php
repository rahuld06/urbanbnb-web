<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Services\Payments\Payouts\RazorpayXPayoutGateway;
use App\Services\Payments\Razorpay\PayoutBeneficiaryService;
use App\Services\Payments\Razorpay\RazorpayException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayoutAccountController extends Controller
{
    public function edit(Request $request): View
    {
        $profile = $request->user()->hostProfile()->firstOrFail();
        return view('host.payout-account', [
            'profile' => $profile,
            'label' => $profile->razorpayx_fund_account_id ? RazorpayXPayoutGateway::label($profile) : null,
            'cooldownHours' => (int) config('payments.destination_change_cooldown_hours'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'method'         => ['required', Rule::in(['bank_account', 'vpa'])],
            'account_holder' => ['required', 'string', 'min:3', 'max:120'],
            'ifsc'           => ['required_if:method,bank_account', 'nullable', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'account_number' => ['required_if:method,bank_account', 'nullable', 'digits_between:9,18', 'confirmed'],
            'vpa'            => ['required_if:method,vpa', 'nullable', 'regex:/^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/'],
        ]);

        if (!config('payments.razorpayx.key_id')) {
            $profile = $request->user()->hostProfile()->firstOrFail();
            $profile->forceFill([
                'payout_method'                 => $data['method'],
                'bank_account_holder'           => $data['account_holder'],
                'bank_ifsc'                     => $data['method'] === 'bank_account' ? strtoupper($data['ifsc']) : null,
                'bank_account_last4'            => $data['method'] === 'bank_account' ? substr($data['account_number'], -4) : null,
                'vpa_masked'                    => $data['method'] === 'vpa' ? $data['vpa'] : null,
                'payout_destination_changed_at' => now(),
            ])->save();
            return back()->with('status', 'Payout details saved. Admin will verify before payouts are enabled.');
        }

        try {
            PayoutBeneficiaryService::make()->register($request->user()->hostProfile()->firstOrFail(), $data);
        } catch (RazorpayException $e) {
            return back()->with('error', 'Payout account rejected: ' . $e->getMessage());
        }

        return back()->with('status', 'Saved. We are verifying it with a Rs.1 test credit.');
    }
}
