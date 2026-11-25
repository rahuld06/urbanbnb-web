<?php

declare(strict_types=1);

namespace App\Services\Escrow;

/** Immutable price breakdown in minor units (paise). */
final readonly class PriceQuote
{
    public function __construct(
        public string $currency,
        public int $nights,
        public int $nightlyRateMinor,
        public int $subtotalMinor,
        public int $cleaningFeeMinor,
        public int $guestServiceFeeMinor,
        public int $totalMinor,
        public int $commissionRateBps,
        public int $platformCommissionMinor,
        public int $hostPayoutMinor,
        /** @var list<array{label: string, change: string}> what moved the nightly rate, for the guest to see */
        public array $adjustments = [],
        /** Charged for guests above the listing's included number, already inside the base. */
        public int $extraGuestFeeMinor = 0,
        public int $extraGuests = 0,
        /** Refundable deposit, charged with the stay but never part of the base, fee or commission. */
        public int $securityDepositMinor = 0,
        /** GST on the guest service fee, added on top (0 while GST-on-top is off). */
        public int $feeGstMinor = 0,
        /** GST on the stay, collected by UrbanBnB as e-commerce operator (0 while off or below the threshold). */
        public int $roomGstMinor = 0,
        public int $roomGstBps = 0,
    ) {}

    /** All GST in the total: what the platform collects and pays to the government. */
    public function taxMinor(): int
    {
        return $this->feeGstMinor + $this->roomGstMinor;
    }

    /** Guest-facing view. Commission and payout are host-side and never sent to guests. */
    public function toGuestArray(): array
    {
        return [
            'adjustments' => $this->adjustments,
            'currency' => $this->currency,
            'nights' => $this->nights,
            'nightly_rate_minor' => $this->nightlyRateMinor,
            'subtotal_minor' => $this->subtotalMinor,
            'cleaning_fee_minor' => $this->cleaningFeeMinor,
            'extra_guests' => $this->extraGuests,
            'extra_guest_fee_minor' => $this->extraGuestFeeMinor,
            'security_deposit_minor' => $this->securityDepositMinor,
            'service_fee_minor' => $this->guestServiceFeeMinor,
            'fee_gst_minor' => $this->feeGstMinor,
            'room_gst_minor' => $this->roomGstMinor,
            'room_gst_rate_bps' => $this->roomGstBps,
            'gst_minor' => $this->taxMinor(),
            'total_minor' => $this->totalMinor,
        ];
    }
}
