<?php

declare(strict_types=1);

namespace App\Services\Payments\Razorpay;

use App\Models\HostProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registers a host's bank account / UPI ID as a RazorpayX fund account and
 * runs a penny-drop validation. Only masked details are stored locally.
 */
final class PayoutBeneficiaryService
{
    public function __construct(private readonly RazorpayClient $api) {}

    public static function make(): self
    {
        return new self(RazorpayClient::payouts());
    }

    /**
     * @param array{method: 'bank_account'|'vpa', account_holder: string, ifsc?: string, account_number?: string, vpa?: string} $data
     */
    public function register(HostProfile $profile, array $data): HostProfile
    {
        $user = $profile->user;

        $contactId = $profile->razorpayx_contact_id ?? $this->api->post('/contacts', [
            'name' => $data['account_holder'],
            'email' => $user->email,
            'contact' => $user->phone ? ltrim($user->phone, '+') : null,
            'type' => 'vendor',
            'reference_id' => 'host_'.$profile->id,
            'notes' => ['user_id' => (string) $user->id],
        ])['id'];

        $fundAccount = $this->api->post('/fund_accounts', $data['method'] === 'vpa'
            ? ['contact_id' => $contactId, 'account_type' => 'vpa', 'vpa' => ['address' => $data['vpa']]]
            : ['contact_id' => $contactId, 'account_type' => 'bank_account', 'bank_account' => [
                'name' => $data['account_holder'],
                'ifsc' => strtoupper($data['ifsc']),
                'account_number' => $data['account_number'],
            ]]);

        $previous = $profile->razorpayx_fund_account_id;

        DB::transaction(function () use ($profile, $data, $contactId, $fundAccount, $previous) {
            $profile->forceFill([
                'razorpayx_contact_id' => $contactId,
                'razorpayx_fund_account_id' => $fundAccount['id'],
                'payout_method' => $data['method'],
                'bank_account_holder' => $data['account_holder'],
                'bank_name' => $fundAccount['bank_account']['bank_name'] ?? null,
                'bank_ifsc' => $data['method'] === 'bank_account' ? strtoupper($data['ifsc']) : null,
                'bank_account_last4' => $data['method'] === 'bank_account' ? substr($data['account_number'], -4) : null,
                'vpa_masked' => $data['method'] === 'vpa' ? self::maskVpa($data['vpa']) : null,
                'bank_validation_id' => null,
                'bank_validated_at' => null,
                'bank_registered_name' => null,
                'is_bank_mandate_verified' => false,
                // Starting the cooldown on first registration is harmless and simpler.
                'payout_destination_changed_at' => now(),
            ])->save();
        });

        if ($previous && $previous !== $fundAccount['id']) {
            try {
                $this->api->patch("/fund_accounts/{$previous}", ['active' => false]);
            } catch (RazorpayException $e) {
                Log::channel('escrow')->warning('razorpayx.deactivate_failed', ['fa' => $previous, 'error' => $e->getMessage()]);
            }
        }

        $this->startValidation($profile->refresh());

        return $profile;
    }

    /** Penny drop: ₹1 credit that returns the bank's registered account name. */
    public function startValidation(HostProfile $profile): void
    {
        $validation = $this->api->post('/fund_accounts/validations', [
            'account_number' => config('payments.razorpayx.account_number'),
            'fund_account' => ['id' => $profile->razorpayx_fund_account_id],
            'amount' => 100,
            'currency' => 'INR',
            'notes' => ['host_profile_id' => (string) $profile->id],
        ]);

        $profile->forceFill(['bank_validation_id' => $validation['id']])->save();

        if (($validation['status'] ?? null) === 'completed') {
            $this->applyValidation($validation);
        }
    }

    /** From the fund_account.validation.completed / .failed webhook. */
    public function applyValidation(array $validation): void
    {
        $profile = HostProfile::query()->where('bank_validation_id', $validation['id'])->first();
        if (! $profile) {
            return;
        }

        $results = $validation['results'] ?? [];
        $active = ($results['account_status'] ?? null) === 'active';
        $registered = (string) ($results['registered_name'] ?? '');

        // Name must broadly match; mismatches go to an admin instead of auto-approving.
        similar_text(self::norm($registered), self::norm((string) $profile->bank_account_holder), $pct);
        $nameMatches = $registered !== '' && $pct >= 70;

        $profile->forceFill([
            'bank_registered_name' => $registered ?: null,
            'bank_validated_at' => $active && $nameMatches ? now() : null,
            'is_bank_mandate_verified' => $active && $nameMatches,
        ])->save();

        if ($active && $nameMatches && config('payments.payout_driver') === \App\Enums\PayoutDriver::RazorpayRoute->value) {
            try {
                RouteAccountService::make()->setUp($profile->refresh());
            } catch (\Throwable $e) {
                report($e);   // an admin can retry from the host's page
            }
        }

        if ($active && ! $nameMatches) {
            Log::channel('escrow')->warning('razorpayx.name_mismatch', [
                'host_profile' => $profile->id, 'registered' => $registered, 'given' => $profile->bank_account_holder,
            ]);
        }
    }

    private static function norm(string $s): string
    {
        return preg_replace('/[^a-z]/', '', strtolower($s));
    }

    private static function maskVpa(string $vpa): string
    {
        [$user, $handle] = array_pad(explode('@', $vpa, 2), 2, '');

        return substr($user, 0, 2).str_repeat('*', max(strlen($user) - 2, 2)).'@'.$handle;
    }
}
