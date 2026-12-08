<?php

declare(strict_types=1);

namespace App\Services\Host;

use App\Enums\PayoutDriver;
use App\Models\HostProfile;
use App\Services\Payments\Razorpay\PayoutBeneficiaryService;
use App\Services\Payments\Razorpay\RazorpayException;

/**
 * Saves where a host is paid, the same way from the payout page and from the
 * onboarding form.
 *
 * With RazorpayX configured, the account is registered as a fund account and
 * verified with a ₹1 test credit. Without it (testing), only masked details are
 * kept and an admin verifies them.
 *
 * The full account number is stored (encrypted with APP_KEY) only when payouts
 * go through Razorpay Route, which needs it to open the host's linked account
 * after the ₹1 check. With RazorpayX payouts it is never stored.
 */
final class PayoutAccountSetup
{
    /**
     * @param array{method: string, account_holder: string, ifsc?: ?string, account_number?: ?string, vpa?: ?string} $data
     * @return array{ok: bool, message: string}
     */
    public function save(HostProfile $profile, array $data): array
    {
        if ($data['method'] === 'bank_account') {
            $profile->forceFill(array_filter([
                'bank_name' => filled($data['bank_name'] ?? null) ? trim((string) $data['bank_name']) : null,
                'bank_account_type' => $data['account_type'] ?? null,
            ], fn ($v) => $v !== null));
        }

        // Manual payouts: keep the full details (encrypted) for the admin who pays,
        // and wait for an admin to check them. No RazorpayX call.
        if (config('payments.payout_driver') === PayoutDriver::Manual->value) {
            $isBank = $data['method'] === 'bank_account';
            $profile->forceFill([
                'payout_method' => $data['method'],
                'bank_account_holder' => $data['account_holder'],
                'bank_name' => $isBank ? ($data['bank_name'] ?? $profile->onboarding['bank_name'] ?? null) : null,
                'bank_ifsc' => $isBank ? strtoupper((string) $data['ifsc']) : null,
                'bank_account_last4' => $isBank ? substr((string) $data['account_number'], -4) : null,
                'bank_account_number_encrypted' => $isBank ? (string) $data['account_number'] : null,
                'vpa_masked' => $isBank ? null : self::maskVpa((string) $data['vpa']),
                'vpa_encrypted' => $isBank ? null : (string) $data['vpa'],
                'bank_registered_name' => null,
                'bank_validated_at' => null,
                'is_bank_mandate_verified' => false,
                'payout_destination_changed_at' => now(),
            ])->save();

            return ['ok' => true, 'message' => 'Saved. Our team will check these details before your first payout.'];
        }

        $profile->forceFill([
            'bank_account_number_encrypted' => $data['method'] === 'bank_account'
                && config('payments.payout_driver') === PayoutDriver::RazorpayRoute->value
                ? (string) $data['account_number'] : null,
        ])->save();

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

    private static function maskVpa(string $vpa): string
    {
        [$user, $handle] = array_pad(explode('@', $vpa, 2), 2, '');

        return substr($user, 0, 2).str_repeat('*', max(strlen($user) - 2, 2)).'@'.$handle;
    }
}
