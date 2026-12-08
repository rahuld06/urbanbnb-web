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
            'label' => $profile->razorpayx_fund_account_id ? RazorpayXPayoutGateway::label($profile)
                : ($profile->payout_method ? \App\Services\Payments\Payouts\ManualPayoutGateway::label($profile) : null),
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
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_type' => ['nullable', Rule::in(['savings', 'current'])],
            'vpa'            => ['required_if:method,vpa', 'nullable', 'regex:/^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/'],
        ]);

        $result = app(\App\Services\Host\PayoutAccountSetup::class)
            ->save($request->user()->hostProfile()->firstOrFail(), $data);

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }
}
