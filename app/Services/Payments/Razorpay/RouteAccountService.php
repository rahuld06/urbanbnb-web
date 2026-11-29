<?php

declare(strict_types=1);

namespace App\Services\Payments\Razorpay;

use App\Models\HostProfile;
use App\Support\Audit;
use Illuminate\Support\Facades\Log;

/**
 * Opens a Razorpay Route linked account (acc_…) for a host, so their share of
 * each booking can be transferred on hold at capture and released later.
 *
 *   1. POST  /v2/accounts                              the host's business
 *   2. POST  /v2/accounts/{acc}/stakeholders           the person, with their PAN
 *   3. POST  /v2/accounts/{acc}/products               request "route"
 *   4. PATCH /v2/accounts/{acc}/products/{product}     settlement bank account
 *
 * Every step is skipped when its id is already stored, so running it again
 * after a failure carries on where it stopped. Razorpay then reviews the
 * account; product.route.* webhooks (or refresh()) mark it activated, and only
 * then can the host's listings go live and receive payouts.
 */
final class RouteAccountService
{
    public function __construct(private readonly RazorpayClient $api) {}

    public static function make(): self
    {
        $c = config('payments.razorpay');

        // Route uses the payment gateway's keys, on the v2 API.
        return new self(new RazorpayClient((string) $c['key_id'], (string) $c['key_secret'], 'https://api.razorpay.com/v2'));
    }

    /** What is still missing before an account can be opened, in words for the host or admin. */
    public static function missing(HostProfile $profile): array
    {
        $missing = [];
        if (blank($profile->legal_name)) {
            $missing[] = 'legal name';
        }
        if (! in_array($profile->business_type, ['individual', 'proprietorship'], true)) {
            $missing[] = 'business type';
        }
        if (blank($profile->pan_encrypted)) {
            $missing[] = 'PAN';
        }
        if ($profile->payout_method !== 'bank_account' || blank($profile->bank_account_number_encrypted) || blank($profile->bank_ifsc)) {
            $missing[] = 'bank account (Route cannot pay to a UPI ID)';
        }
        if (config('payments.require_bank_validation') && ! $profile->is_bank_mandate_verified) {
            $missing[] = 'a passed ₹1 bank check with a matching name';
        }

        return $missing;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function setUp(HostProfile $profile): array
    {
        if ($profile->razorpay_route_active) {
            return ['ok' => true, 'message' => 'Route account is already active.'];
        }
        if ($missing = self::missing($profile)) {
            return ['ok' => false, 'message' => 'Cannot open a Route account yet. Missing: '.implode(', ', $missing).'.'];
        }

        $user = $profile->user;
        $listing = $user->listings()->oldest()->first();

        try {
            // 1. Linked account
            if (! $profile->razorpay_linked_account_id) {
                $account = $this->api->post('/accounts', array_filter([
                    'email' => $user->email,
                    'phone' => $user->phone ? substr(preg_replace('/\D/', '', $user->phone), -10) : null,
                    'type' => 'route',
                    'reference_id' => 'host_'.$profile->id,
                    'legal_business_name' => $profile->legal_name,
                    'business_type' => $profile->business_type,
                    'contact_name' => $profile->legal_name,
                    'profile' => [
                        'category' => config('payments.route.category'),
                        'subcategory' => config('payments.route.subcategory'),
                        'addresses' => ['registered' => array_filter([
                            'street1' => mb_substr((string) ($listing?->address_line1 ?: $listing?->locality ?: $profile->residence_city), 0, 100),
                            'street2' => mb_substr((string) ($listing?->locality ?: $profile->residence_city), 0, 100),
                            'city' => $listing?->city ?: $profile->residence_city,
                            'state' => strtoupper((string) ($listing?->state ?: $profile->residence_state)),
                            'postal_code' => $listing?->postal_code,
                            'country' => 'IN',
                        ])],
                    ],
                ], fn ($v) => $v !== null && $v !== ''));

                $profile->forceFill(['razorpay_linked_account_id' => $account['id']])->save();
                $this->status($profile, 'created');
            }
            $acc = $profile->razorpay_linked_account_id;

            // 2. Stakeholder (the person behind the account, with their PAN)
            if (! $profile->razorpay_stakeholder_id) {
                $stakeholder = $this->api->post("/accounts/{$acc}/stakeholders", [
                    'name' => $profile->legal_name,
                    'email' => $user->email,
                    'kyc' => ['pan' => strtoupper((string) $profile->pan_encrypted)],
                ]);
                $profile->forceFill(['razorpay_stakeholder_id' => $stakeholder['id']])->save();
            }

            // 3. Ask for Route
            if (! $profile->razorpay_route_product_id) {
                $product = $this->api->post("/accounts/{$acc}/products", [
                    'product_name' => 'route',
                    'tnc_accepted' => true,
                ]);
                $profile->forceFill(['razorpay_route_product_id' => $product['id']])->save();
            }

            // 4. Where Razorpay settles the host's money
            $product = $this->api->patch("/accounts/{$acc}/products/{$profile->razorpay_route_product_id}", [
                'settlements' => [
                    'account_number' => (string) $profile->bank_account_number_encrypted,
                    'ifsc_code' => strtoupper((string) $profile->bank_ifsc),
                    'beneficiary_name' => $profile->bank_registered_name ?: $profile->bank_account_holder,
                ],
                'tnc_accepted' => true,
            ]);
        } catch (RazorpayException $e) {
            $this->status($profile, 'failed', $e->getMessage());
            Log::channel('escrow')->warning('route.setup_failed', ['host_profile' => $profile->id, 'error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Razorpay refused the Route account: '.$e->getMessage()];
        }

        $this->applyProduct($profile, $product);
        Audit::record('host.route_requested', $profile, label: $profile->legal_name, new: ['account' => $acc]);

        return ['ok' => true, 'message' => $profile->razorpay_route_active
            ? 'Route account is active.'
            : 'Route account requested. Razorpay is reviewing it.'];
    }

    /** Asks Razorpay for the current state (admin button, and a fallback when a webhook was missed). */
    public function refresh(HostProfile $profile): HostProfile
    {
        if ($profile->razorpay_linked_account_id && $profile->razorpay_route_product_id) {
            $this->applyProduct($profile, $this->api->get(
                "/accounts/{$profile->razorpay_linked_account_id}/products/{$profile->razorpay_route_product_id}"));
        }

        return $profile->refresh();
    }

    /** From product.route.* and account.* webhooks. */
    public static function applyWebhook(string $event, array $payload): void
    {
        $accountId = $payload['merchant_product']['entity']['merchant_id']
            ?? $payload['account']['entity']['id']
            ?? $payload['account_id'] ?? null;
        $profile = $accountId ? HostProfile::query()->where('razorpay_linked_account_id', $accountId)->first() : null;
        if (! $profile) {
            return;
        }

        // product.route.activated → activated, account.suspended → suspended, …
        $state = substr($event, strrpos($event, '.') + 1);
        if (str_starts_with($event, 'account.') && ! in_array($state, ['suspended', 'rejected'], true)) {
            return;   // the product status is what decides whether money can be routed
        }
        (new self(RazorpayClient::payments()))->status($profile, $state);
    }

    private function applyProduct(HostProfile $profile, array $product): void
    {
        $state = (string) ($product['activation_status'] ?? 'under_review');
        $note = collect($product['requirements'] ?? [])
            ->map(fn ($r) => trim(($r['field_reference'] ?? '').' '.($r['reason_code'] ?? '')))
            ->filter()->implode('; ');

        $this->status($profile, $state, $note ?: null);
    }

    private function status(HostProfile $profile, string $state, ?string $note = null): void
    {
        $wasActive = (bool) $profile->razorpay_route_active;
        $profile->forceFill([
            'razorpay_route_status' => $state,
            'razorpay_route_active' => $state === 'activated',
            'razorpay_route_note' => $note ? mb_substr($note, 0, 500) : null,
            'razorpay_route_updated_at' => now(),
        ])->save();

        if ($wasActive !== ($state === 'activated')) {
            Audit::record($state === 'activated' ? 'host.route_activated' : 'host.route_deactivated', $profile,
                label: $profile->legal_name, new: ['status' => $state]);
        }
    }
}
