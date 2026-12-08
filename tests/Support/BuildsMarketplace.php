<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\HostStatus;
use App\Enums\ListingStatus;
use App\Enums\UserRole;
use App\Models\HostProfile;
use App\Models\Listing;
use App\Models\ListingUnit;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/** Small builders so each test reads as the scenario it checks. */
trait BuildsMarketplace
{
    protected function makeUser(array $attrs = [], UserRole $role = UserRole::Customer): User
    {
        // Test guests have given their ID (booking needs it); pass is_identity_verified => false to test without.
        $user = User::factory()->create($attrs + ['is_identity_verified' => true]);
        $user->forceFill(['role' => $role])->save();

        return $user->refresh();
    }

    protected function makeHost(): User
    {
        $host = $this->makeUser([], UserRole::Host);

        HostProfile::query()->forceCreate([
            'user_id' => $host->id,
            'display_name' => 'Test Host',
            'status' => HostStatus::Approved,
            'razorpayx_fund_account_id' => 'fa_'.bin2hex(random_bytes(4)),
            'razorpayx_contact_id' => 'cont_'.bin2hex(random_bytes(4)),
            'bank_validated_at' => now(),
            'is_bank_mandate_verified' => true,
            'payout_method' => 'bank_account',
        ]);

        return $host;
    }

    /** The tax and legal details a host must give before approval (documents are separate). */
    protected function giveLegalDetails(User $host): void
    {
        $host->forceFill(['date_of_birth' => '1990-04-12', 'phone' => '+9198'.random_int(10000000, 99999999),
            'is_phone_verified' => true, 'is_email_verified' => true, 'email_verified_at' => now()])->save();
        $host->hostProfile()->firstOrFail()->forceFill([
            'legal_name' => 'Test Host', 'pan_encrypted' => 'ABCPE1234F', 'pan_last4' => '234F',
            'residence_address' => '12 Test Road', 'residence_city' => 'Shillong',
            'residence_state' => 'Meghalaya', 'residence_pincode' => '793001',
            'id_document_type' => 'aadhaar', 'id_number_last4' => '4321',
            'agreement_name' => 'Test Host', 'agreement_accepted_at' => now(), 'agreement_version' => '2026-11',
            'host_relationship' => 'owner', 'property_address_line1' => 'House 4', 'property_locality' => 'Laitumkhrah',
            'property_city' => 'Shillong', 'property_state' => 'Meghalaya', 'property_pincode' => '793003',
            'property_landmark' => 'Near the museum', 'property_latitude' => 25.5729, 'property_longitude' => 91.8968,
            'property_location_source' => 'gps',
        ])->save();
    }

    /** Every document approval needs, as [type, side]. */
    protected function kycDocumentsForApproval(): array
    {
        return [['government_id', 'front'], ['government_id', 'back'], ['selfie', 'front'], ['pan', 'front'],
            ['property_ownership', 'front'], ['bank_proof', 'front']];
    }

    protected function makeListing(User $host, array $attrs = []): Listing
    {
        $listing = Listing::query()->forceCreate(array_merge([
            'host_id' => $host->id,
            'title' => 'Garden homestay in Shillong',
            'slug' => 'garden-'.bin2hex(random_bytes(3)),
            'description' => 'A quiet homestay with a garden and mountain views for testing.',
            'category' => 'private_villa',
            'status' => ListingStatus::Approved,
            'address_line1' => '12 Test Road',
            'city' => 'Shillong',
            'state' => 'Meghalaya',
            'country_code' => 'IN',
            'latitude' => 25.5788,
            'longitude' => 91.8933,
            'max_guests' => 6,
            'nightly_price_minor' => 400_000,
            'cleaning_fee_minor' => 100_000,
            'min_nights' => 1,
            'max_nights' => 30,
            'approved_at' => now(),
        ], $attrs));

        // Pick up the column defaults (currency, times, timezone) exactly as a loaded listing has them.
        return $listing->refresh();
    }

    protected function makeUnit(Listing $listing, string $name, array $attrs = []): ListingUnit
    {
        return $listing->units()->create(array_merge([
            'name' => $name, 'max_guests' => 2, 'bedrooms' => 1, 'beds' => 1,
        ], $attrs));
    }

    /** Razorpay answers, with a distinct id for every refund so several can be told apart. */
    protected function fakeRazorpay(): void
    {
        $refunds = 0;
        $orders = 0;

        Http::fake([
            '*/orders' => function () use (&$orders) {
                return Http::response(['id' => 'order_test_'.(++$orders)]);
            },
            '*/payments/pay_test_1/refunds' => Http::response(['items' => []]),
            '*/payments/pay_test_1/refund' => function () use (&$refunds) {
                return Http::response(['id' => 'rfnd_test_'.(++$refunds)]);
            },
            '*/payments/pay_test_1/capture' => Http::response(['id' => 'pay_test_1', 'status' => 'captured']),
            '*/payments/pay_test_1' => Http::response(['id' => 'pay_test_1', 'status' => 'authorized', 'order_id' => 'order_test_1']),
        ]);

        Notification::fake();
    }

    /** @return array<int, array> every request body sent to the refund endpoint, in order */
    protected function refundCalls(): array
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/refund'))
            ->map(fn ($pair) => $pair[0]->data())->values()->all();
    }
}
