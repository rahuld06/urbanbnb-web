<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Http\Controllers\Controller;
use App\Services\Payments\Payouts\ManualPayoutGateway;
use App\Services\Payments\Payouts\RazorpayXPayoutGateway;
use App\Services\Host\PayoutAccountSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Where RazorpayX sends the host's money ("Primary Account: HDFC Bank ****4401"). */
class BankAccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->present($request->user()->hostProfile()->firstOrFail()));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['bank_account', 'vpa'])],
            'account_holder' => ['required', 'string', 'min:3', 'max:120'],
            'ifsc' => ['required_if:method,bank_account', 'nullable', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'account_number' => ['required_if:method,bank_account', 'nullable', 'digits_between:9,18', 'confirmed'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_type' => ['nullable', Rule::in(['savings', 'current'])],
            'vpa' => ['required_if:method,vpa', 'nullable', 'regex:/^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/'],
        ]);

        // Same path as the website's payout page, so manual payouts (no RazorpayX
        // keys) save the details for an admin to check instead of failing.
        $profile = $request->user()->hostProfile()->firstOrFail();
        $result = app(PayoutAccountSetup::class)->save($profile, $data);

        if (! $result['ok']) {
            return response()->json(['code' => 'PAYOUT_ACCOUNT_REJECTED', 'message' => $result['message']], 422);
        }

        return response()->json($this->present($profile->refresh()) + ['message' => $result['message']], 201);
    }

    private function present($p): array
    {
        $cooldown = (int) config('payments.destination_change_cooldown_hours');

        return [
            'method' => $p->payout_method,
            'label' => $p->razorpayx_fund_account_id ? RazorpayXPayoutGateway::label($p)
                : ($p->payout_method ? ManualPayoutGateway::label($p) : null),
            'account_holder' => $p->bank_account_holder,
            'ifsc' => $p->bank_ifsc,
            'bank_name' => $p->bank_name,
            'account_type' => $p->bank_account_type,
            'verification' => match (true) {
                $p->bank_validated_at !== null => 'verified',
                $p->bank_registered_name !== null => 'name_mismatch',   // admin review
                $p->bank_validation_id !== null, $p->payout_method !== null => 'pending',
                default => 'not_added',
            },
            'payouts_paused_until' => $p->payout_destination_changed_at?->copy()->addHours($cooldown)->isFuture()
                ? $p->payout_destination_changed_at->copy()->addHours($cooldown)->toIso8601String()
                : null,
        ];
    }
}
