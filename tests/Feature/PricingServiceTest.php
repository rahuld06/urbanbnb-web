<?php

use App\Models\Listing;
use App\Services\Escrow\PricingService;
use Carbon\CarbonImmutable;

it('matches the checkout design and keeps the escrow split invariant', function () {
    config(['escrow.guest_service_fee_bps' => 297, 'escrow.commission_rate_bps' => 500]);

    $listing = new Listing(['nightly_price_minor' => 480_000, 'cleaning_fee_minor' => 150_000, 'security_deposit_minor' => 0, 'currency' => 'INR']);

    $q = app(PricingService::class)->quote(
        $listing,
        CarbonImmutable::parse('2026-03-14'),
        CarbonImmutable::parse('2026-03-20'),
    );

    expect($q->nights)->toBe(6)
        ->and($q->subtotalMinor)->toBe(2_880_000)          // ₹28,800
        ->and($q->guestServiceFeeMinor)->toBe(89_991)      // ≈ ₹900
        ->and($q->platformCommissionMinor)->toBe(151_500)  // 5% of ₹30,300
        ->and($q->hostPayoutMinor)->toBe(2_878_500)
        ->and($q->totalMinor)->toBe($q->guestServiceFeeMinor + $q->platformCommissionMinor + $q->hostPayoutMinor);
});
