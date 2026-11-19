<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Models\Listing;
use App\Services\Pricing\PricingEngine;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 *   base          = nightly × nights + cleaning
 *   guest fee     = base × guest_fee_bps
 *   total (gross) = base + guest fee                 ← charged to the guest
 *   commission    = base × commission_bps            ← kept by the platform at payout
 *   host payout   = base − commission                ← transferred to the host
 *
 * Invariant: gross = guest fee + commission + host payout (also a DB CHECK constraint).
 */
final class PricingService
{
    public function __construct(private readonly PricingEngine $engine) {}

    public function quote(Listing $listing, CarbonImmutable $checkIn, CarbonImmutable $checkOut): PriceQuote
    {
        $nights = (int) $checkIn->diffInDays($checkOut);

        if ($nights < 1) {
            throw new InvalidArgumentException('Check-out must be after check-in.');
        }

        /*
        | The engine moves the nightly rate only. Everything below is calculated
        | from the adjusted base exactly as before, so the invariant holds and
        | the booking still stores the rate it was quoted.
        */
        $pricing = $this->engine->nightlyFor($listing, $checkIn, $checkOut);
        $nightly = $pricing['nightly_minor'];

        $subtotal = $nightly * $nights;
        $cleaning = $listing->cleaning_fee_minor;
        $base = $subtotal + $cleaning;

        $guestFee = self::bps($base, Settings::get('guest_service_fee_bps'));
        $commissionBps = Settings::get('commission_rate_bps');
        $commission = self::bps($base, $commissionBps);

        return new PriceQuote(
            currency: $listing->currency,
            nights: $nights,
            nightlyRateMinor: $nightly,
            subtotalMinor: $subtotal,
            cleaningFeeMinor: $cleaning,
            guestServiceFeeMinor: $guestFee,
            totalMinor: $base + $guestFee,
            commissionRateBps: $commissionBps,
            platformCommissionMinor: $commission,
            hostPayoutMinor: $base - $commission,
            adjustments: $pricing['applied'],
        );
    }

    /** Integer basis-point maths with half-up rounding. No floats touch money. */
    private static function bps(int $amountMinor, int $bps): int
    {
        return intdiv($amountMinor * $bps + 5_000, 10_000);
    }
}
