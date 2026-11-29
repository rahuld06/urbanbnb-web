<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Models\Listing;
use App\Models\ListingUnit;
use App\Services\Pricing\PricingEngine;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 *   base          = nightly × nights + extra-guest fee + cleaning
 *   guest fee     = base × guest_fee_bps
 *   deposit       = the listing's security deposit, held apart from everything else
 *   commission    = base × commission_bps            ← kept by the platform at payout
 *
 * While GST-on-top is enabled (all zero otherwise):
 *   fee GST        = guest fee × fee_gst_bps                  ← guest pays
 *   commission GST = commission × fee_gst_bps                 ← guest or host pays (setting)
 *   room GST       = base × slab rate by per-night value      ← guest pays
 *   TCS            = base × tcs_bps, only for a host with a verified GSTIN
 *
 *   total (gross) = base + guest fee + fee GST + room GST + deposit
 *                   (+ commission GST when the guest pays it)
 *   host payout   = base − commission
 *                   (− commission GST when the host pays it)
 *                   (+ room GST − TCS when the host is GST-registered)
 *   tax           = fee GST + commission GST + TCS
 *                   (+ room GST when the host is not GST-registered: UrbanBnB pays it, s.9(5))
 *
 * Invariant: gross = guest fee + commission + host payout + deposit + tax
 * (also a DB CHECK constraint). The deposit never earns fees, commission or GST.
 */
final class PricingService
{
    public function __construct(private readonly PricingEngine $engine) {}

    public function quote(
        Listing $listing,
        CarbonImmutable $checkIn,
        CarbonImmutable $checkOut,
        int $guests = 1,
        ?ListingUnit $unit = null,
    ): PriceQuote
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
        $pricing = $this->engine->nightlyFor($listing, $checkIn, $checkOut, $unit?->priceMinor($listing));
        $nightly = $pricing['nightly_minor'];

        $subtotal = $nightly * $nights;
        $cleaning = $listing->cleaning_fee_minor;

        // Extra-guest pricing only exists when the host set how many guests the
        // nightly price already covers. Infants are not counted by the caller.
        $included = $listing->base_guests;
        $extraGuests = $included !== null && $listing->extra_guest_fee_minor > 0
            ? max(0, $guests - $included)
            : 0;
        $extraFee = $extraGuests * $listing->extra_guest_fee_minor * $nights;

        $base = $subtotal + $extraFee + $cleaning;
        $deposit = $listing->security_deposit_minor;

        $guestFee = self::bps($base, Settings::get('guest_service_fee_bps'));
        $commissionBps = Settings::get('commission_rate_bps');
        $commission = self::bps($base, $commissionBps);

        // GST on top (off until confirmed). See the class comment for who pays what.
        [$feeGst, $roomGst, $roomGstBps, $commissionGst, $tcs] = [0, 0, 0, 0, 0];
        $payer = Settings::text('gst_commission_payer') === 'host' ? 'host' : 'guest';
        $registered = false;
        if (Settings::get('gst_on_top_enabled')) {
            $feeGst = self::bps($guestFee, Settings::get('fee_gst_bps'));
            $commissionGst = self::bps($commission, Settings::get('fee_gst_bps'));
            $roomGstBps = self::roomGstBps(intdiv($base, $nights));
            $roomGst = self::bps($base, $roomGstBps);
            $registered = self::hostGstRegistered($listing);
            $tcs = $registered ? self::bps($base, Settings::get('gst_tcs_bps')) : 0;
        }
        $payout = $base - $commission
            - ($payer === 'host' ? $commissionGst : 0)
            + ($registered ? $roomGst - $tcs : 0);

        return new PriceQuote(
            currency: $listing->currency,
            nights: $nights,
            nightlyRateMinor: $nightly,
            subtotalMinor: $subtotal,
            cleaningFeeMinor: $cleaning,
            guestServiceFeeMinor: $guestFee,
            totalMinor: $base + $guestFee + $feeGst + $roomGst + $deposit + ($payer === 'guest' ? $commissionGst : 0),
            commissionRateBps: $commissionBps,
            platformCommissionMinor: $commission,
            hostPayoutMinor: $payout,
            adjustments: $pricing['applied'],
            extraGuestFeeMinor: $extraFee,
            extraGuests: $extraGuests,
            securityDepositMinor: $deposit,
            feeGstMinor: $feeGst,
            roomGstMinor: $roomGst,
            roomGstBps: $roomGstBps,
            commissionGstMinor: $commissionGst,
            commissionGstPayer: $payer,
            hostGstRegistered: $registered,
            tcsMinor: $tcs,
        );
    }

    /** A host counts as GST-registered only once an admin has verified their GSTIN. */
    public static function hostGstRegistered(Listing $listing): bool
    {
        $profile = $listing->host?->hostProfile;

        return (bool) $profile?->isGstRegistered();
    }

    /**
     * Quick estimate for search results (no pricing rules, no extra guests):
     * stay + cleaning + our fee + any GST on top. The real quote is made at checkout.
     */
    public static function estimateTotal(int $nightlyMinor, int $nights, int $cleaningMinor): int
    {
        $base = $nightlyMinor * $nights + $cleaningMinor;
        $fee = self::bps($base, Settings::get('guest_service_fee_bps'));
        $gst = 0;
        if (Settings::get('gst_on_top_enabled')) {
            $gst = self::bps($fee, Settings::get('fee_gst_bps')) + self::bps($base, self::roomGstBps(intdiv($base, max(1, $nights))));
            if (Settings::text('gst_commission_payer') !== 'host') {
                $gst += self::bps(self::bps($base, Settings::get('commission_rate_bps')), Settings::get('fee_gst_bps'));
            }
        }

        return $base + $fee + $gst;
    }

    /**
     * Room GST rate for a per-night value (room, extra guests and cleaning,
     * averaged over the nights): exempt up to the first threshold, the lower
     * rate up to the second, the higher rate above it. Thresholds and rates
     * come from the admin settings.
     */
    public static function roomGstBps(int $perNightMinor): int
    {
        if ($perNightMinor <= Settings::get('gst_room_exempt_upto_minor')) {
            return 0;
        }

        return $perNightMinor <= Settings::get('gst_room_mid_upto_minor')
            ? Settings::get('gst_room_mid_bps')
            : Settings::get('gst_room_high_bps');
    }

    /** Integer basis-point maths with half-up rounding. No floats touch money. */
    private static function bps(int $amountMinor, int $bps): int
    {
        return intdiv($amountMinor * $bps + 5_000, 10_000);
    }
}
