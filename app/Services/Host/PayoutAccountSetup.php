<?php

declare(strict_types=1);

namespace App\Services\Host;

use App\Models\HostProfile;
use App\Services\Payments\Razorpay\PayoutBeneficiaryService;
use App\Services\Payments\Razorpay\RazorpayException;

/**
 * Saves where a host is paid, the same way from the payout page and from the
 * onboarding form.
 *
 * With RazorpayX configured, the account is registered as a fund account and
 * verified with a ₹1 test credit. Without it (testing), only masked details are
 * kept and an admin verifies them. Full account numbers are never stored here.
 */
final class PayoutAccountSetup
{
    /**
     * @param array{method: string, account_holder: string, ifsc?: ?string, account_number?: ?string, vpa?: ?string} $data
     * @return array{ok: bool, message: string}
     */
    public function save(HostProfile $profile, array $data): array
    {
        if (! config('payments.razorpayx.key_id')) {
            $profile->forceFill([
                'payout_method' => $data['method'],
                'bank_account_holder' => $data['account_holder'],
                'bank_ifsc' => $data['method'] === 'bank_account' ? strtoupper((string) $data['ifsc']) : null,
                'bank_account_last4' => $data['method'] === 'bank_account' ? substr((string) $data['account_number'], -4) : null,
                'vpa_masked' => $data['method'] === 'vpa' ? $data['vpa'] : null,
                'payout_destination_changed_at' => now(),
            ])->save();

            return ['ok' => true, 'message' => 'Payout details saved. Admin will verify before payouts are enabled.'];
        }

        try {
            PayoutBeneficiaryService::make()->register($profile, $data);
        } catch (RazorpayException $e) {
            return ['ok' => false, 'message' => 'Payout account rejected: '.$e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Saved. We are verifying it with a ₹1 test credit.'];
    }
}
