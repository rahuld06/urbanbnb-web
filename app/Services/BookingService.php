<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ListingStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\ListingUnit;
use App\Services\Cancellation\CancellationPolicy;
use App\Services\Deposits\DepositService;
use App\Models\User;
use App\Notifications\BookingDeclined;
use App\Notifications\BookingRequestReceived;
use App\Services\Escrow\EscrowService;
use App\Services\Escrow\PricingService;
use App\Services\Payments\Data\AuthorizationResult;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class BookingService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly EscrowService $escrow,
        private readonly DepositService $deposits,
    ) {}

    /**
     * Holds the nights, snapshots the price and opens a manual-capture checkout
     * with the configured gateway (Razorpay by default).
     *
     * @return array{booking: Booking, checkout: array<string, mixed>}
     */
    public function createRequest(
        User $customer,
        Listing $listing,
        CarbonImmutable $checkIn,
        CarbonImmutable $checkOut,
        int $guests,
        ?int $unitId = null,
    ): array {
        $unit = $this->resolveUnit($listing, $unitId);
        $this->assertBookable($customer, $listing, $checkIn, $checkOut, $guests, $unit);
        $quote = $this->pricing->quote($listing, $checkIn, $checkOut, $guests, $unit);
        $unitKey = $unit?->id ?? 0;

        try {
            $booking = DB::transaction(function () use ($customer, $listing, $checkIn, $checkOut, $guests, $quote, $unit, $unitKey) {
                // A room is also blocked by anything placed on the whole property
                // (a host block, an iCal event). The unique key cannot see that,
                // so look for it under a lock before inserting.
                if ($unit !== null) {
                    $wholeBlocked = ListingNight::query()
                        ->where('listing_id', $listing->id)->where('unit_id', 0)
                        ->where('night', '>=', $checkIn->toDateString())
                        ->where('night', '<', $checkOut->toDateString())
                        ->lockForUpdate()->exists();

                    if ($wholeBlocked) {
                        throw EscrowException::datesUnavailable();
                    }
                }

                $booking = Booking::query()->forceCreate([
                    'reference' => 'UB-'.Str::upper(Str::random(8)),
                    'customer_id' => $customer->id,
                    'listing_id' => $listing->id,
                    'unit_id' => $unit?->id,
                    'host_id' => $listing->host_id,
                    'check_in_date' => $checkIn->toDateString(),
                    'check_out_date' => $checkOut->toDateString(),
                    'nights' => $quote->nights,
                    'guests_count' => $guests,
                    'currency' => $quote->currency,
                    'nightly_rate_minor' => $quote->nightlyRateMinor,
                    'subtotal_minor' => $quote->subtotalMinor,
                    'cleaning_fee_minor' => $quote->cleaningFeeMinor,
                    'extra_guest_fee_minor' => $quote->extraGuestFeeMinor,
                    'security_deposit_minor' => $quote->securityDepositMinor,
                    'cancellation_policy' => $listing->cancellation_policy ?? config('cancellation.default'),
                    'guest_service_fee_minor' => $quote->guestServiceFeeMinor,
                    'fee_gst_minor' => $quote->guestFeeGstMinor(),
                    'commission_gst_minor' => $quote->commissionGstMinor,
                    'room_gst_minor' => $quote->roomGstMinor,
                    'room_gst_bps' => $quote->roomGstBps,
                    'total_price_minor' => $quote->totalMinor,
                    'status' => BookingStatus::PendingPayment,
                    'scheduled_arrival_at' => CarbonImmutable::parse(
                        $checkIn->toDateString().' '.$listing->check_in_time,
                        $listing->timezone,
                    )->utc(),
                ]);

                // One INSERT, one unique index: a concurrent booking of any overlapping
                // night fails here instead of producing a double booking.
                $now = now();
                ListingNight::query()->insert(
                    collect(CarbonPeriod::create($checkIn, $checkOut->subDay()))
                        ->map(fn ($night) => [
                            'listing_id' => $listing->id,
                            'unit_id' => $unitKey,
                            'night' => $night->toDateString(),
                            'booking_id' => $booking->id,
                            'source' => 'booking',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])->all()
                );

                /*
                | Preparation nights, if the host asked for them. Inserted
                | separately and allowed to fail quietly: a buffer night that
                | clashes with an existing booking simply does not exist, and
                | that must never block a real reservation.
                */
                if ($listing->preparation_days > 0) {
                    foreach (range(1, $listing->preparation_days) as $offset) {
                        try {
                            ListingNight::query()->insert([
                                'listing_id' => $listing->id,
                                'unit_id' => $unitKey,
                                'night' => $checkOut->addDays($offset - 1)->toDateString(),
                                'booking_id' => $booking->id,
                                'source' => 'preparation',
                                'label' => 'Turnaround after '.$booking->reference,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        } catch (UniqueConstraintViolationException) {
                            // Already taken by a booking or a block. Leave it.
                        }
                    }
                }

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            throw EscrowException::datesUnavailable();
        }

        try {
            $opened = $this->escrow->openCheckout($booking, $quote);
        } catch (Throwable $e) {
            // No money moved; give the dates back.
            $booking->nights()->delete();
            $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now(),
                'cancellation_reason' => 'checkout_failed'])->save();
            throw $e;
        }

        return ['booking' => $booking, 'checkout' => $opened['checkout']];
    }

    /**
     * Single entry point for "the guest has paid", used by the client
     * verification endpoint and by gateway webhooks. Safe to call twice.
     */
    public function handleAuthorized(EscrowTransaction $escrow, AuthorizationResult $auth): Booking
    {
        $firstTime = $this->escrow->markAuthorized($escrow, $auth);
        $booking = $escrow->booking()->with(['listing', 'host'])->firstOrFail();

        if ($firstTime && $booking->listing->instant_book) {
            try {
                $this->approve($booking, $booking->host);
            } catch (Throwable $e) {
                report($e); // capture failure is already recorded on the escrow row
            }
        } elseif ($firstTime) {
            // The clock is already running on this host, so tell them at once.
            $booking->host->notify(new BookingRequestReceived($booking));
        }

        return $booking->refresh();
    }

    public function approve(Booking $booking, User $host): Booking
    {
        $this->assertStatus($booking, BookingStatus::Requested);
        $this->escrow->capture($booking->escrowTransaction, $host);

        return $booking->refresh();
    }

    public function decline(Booking $booking, User $host, ?string $reason): Booking
    {
        $this->assertStatus($booking, BookingStatus::Requested);
        $this->escrow->void($booking->escrowTransaction, 'host_declined', $host);
        $booking->forceFill([
            'status' => BookingStatus::Declined,
            'declined_at' => now(),
            'cancellation_reason' => $reason,
        ])->save();

        $booking->customer->notify(new BookingDeclined($booking));

        return $booking;
    }

    /**
     * Guest cancellation.
     *
     * Before the host has accepted, nothing has been captured, so it is simply
     * voided. After that the listing's cancellation tier decides how much of the
     * stay comes back. A security deposit always comes back in full, and a
     * listing on the original 'platform' policy still refunds everything.
     */
    public function cancelByCustomer(Booking $booking, User $customer, ?string $reason): Booking
    {
        $escrow = $booking->escrowTransaction;
        $refundMinor = null;

        match ($booking->status) {
            BookingStatus::PendingPayment, BookingStatus::Requested => $this->escrow->void($escrow, 'guest_cancelled', $customer),
            BookingStatus::Confirmed => $refundMinor = $this->refundConfirmed($booking, $escrow, $customer),
            default => throw new EscrowException('This booking can no longer be cancelled. Open a dispute instead.', 'NOT_CANCELLABLE', 409),
        };

        $booking->forceFill([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $customer->id,
            'cancellation_reason' => $reason,
            'cancellation_refund_minor' => $refundMinor,
        ])->save();

        return $booking;
    }

    /** What the guest would get back if they cancelled right now. For the confirmation dialog. */
    public function cancellationPreview(Booking $booking): array
    {
        $escrow = $booking->escrowTransaction;
        $stay = self::stayValue($escrow);

        $calc = CancellationPolicy::refund(
            (string) $booking->cancellation_policy,
            $booking->scheduled_arrival_at,
            now(),
            $stay,
            $escrow->deposit_minor,
        );

        $full = $calc['bps'] >= 10_000;

        return [
            'bps' => $calc['bps'],
            'refund_minor' => $full
                ? $escrow->gross_amount_minor
                : $calc['stay_refund_minor'] + self::roomGstShare($escrow, $calc['stay_refund_minor'])[0] + $calc['deposit_refund_minor'],
        ];
    }

    /**
     * The stay itself (room, extra guests, cleaning): what the guest paid minus
     * the deposit, our fee and every GST the guest paid. Cancellation tiers
     * apply to this; our fee and its GST are not refunded on a partial
     * cancellation (as before GST existed).
     *
     * tax_minor also holds GST the guest did not pay on top (commission GST
     * taken from the host, TCS), and a registered host's room GST sits in the
     * payout instead of tax_minor, so both are corrected for here.
     */
    private static function stayValue(EscrowTransaction $escrow): int
    {
        $guestPaidTax = $escrow->tax_minor - $escrow->tcs_minor
            - ($escrow->commission_gst_payer === 'host' ? $escrow->commission_gst_minor : 0);

        return $escrow->gross_amount_minor - $escrow->deposit_minor - $escrow->guest_service_fee_minor
            - $guestPaidTax - $escrow->room_gst_to_host_minor;
    }

    /**
     * Room GST goes back in the same proportion as the stay it was charged on.
     *
     * @return array{0: int, 1: int} [all room GST to hand back, the part that comes from GST UrbanBnB holds]
     *                               (the rest belongs to a registered host and comes out of their payout)
     */
    private static function roomGstShare(EscrowTransaction $escrow, int $stayRefundMinor): array
    {
        $stay = self::stayValue($escrow);
        $roomGst = $escrow->room_gst_minor + $escrow->room_gst_to_host_minor;
        if ($roomGst < 1 || $stay < 1 || $stayRefundMinor < 1) {
            return [0, 0];
        }
        $share = min($roomGst, intdiv($roomGst * $stayRefundMinor + intdiv($stay, 2), $stay));
        $held = min($escrow->room_gst_minor, intdiv($escrow->room_gst_minor * $stayRefundMinor + intdiv($stay, 2), $stay));

        return [$share, $held];
    }

    /** @return int total paid back to the guest, in paise */
    private function refundConfirmed(Booking $booking, EscrowTransaction $escrow, User $customer): int
    {
        $preview = $this->cancellationPreview($booking);

        // Full refund, or a driver that cannot split a payment: pay everything back.
        if ($preview['bps'] >= 10_000
            || ($preview['bps'] < 10_000 && ! $this->canSplit($escrow))) {
            $this->escrow->refund($escrow, 'guest_cancelled_before_arrival', $customer);

            return $escrow->gross_amount_minor;
        }

        $stay = self::stayValue($escrow);
        $calc = CancellationPolicy::refund((string) $booking->cancellation_policy,
            $booking->scheduled_arrival_at, now(), $stay, $escrow->deposit_minor);

        // The host always keeps at least ₹1 of a partial refund; a full one is the other branch.
        $stayRefund = min($calc['stay_refund_minor'], max(0, $escrow->payableToHostMinor() - 100));
        // The matching room GST goes back too: from the GST UrbanBnB holds, or for a
        // GST-registered host, from the room GST that was going out with their payout.
        [$gstBack, $gstFromTax] = self::roomGstShare($escrow, $stayRefund);
        $paid = 0;

        if ($stayRefund > 0) {
            $this->escrow->refundPartial($escrow, $stayRefund + $gstBack, 'guest_cancelled_partial', $customer,
                taxPortionMinor: $gstFromTax);
            $paid += $stayRefund + $gstBack;
        }

        // The guest never arrives, so the host's 24-hour countdown has to start now.
        $this->escrow->scheduleRelease($escrow, now()->addHours(24), 'Guest cancelled; the host keeps the non-refundable part.');
        $booking->nights()->delete();

        if ($escrow->deposit_minor > 0) {
            $this->deposits->returnHeld($escrow->refresh(), $customer, 'security_deposit_returned_on_cancel');
            $paid += $escrow->deposit_minor;
        }

        return $paid;
    }

    private function canSplit(EscrowTransaction $escrow): bool
    {
        return app(\App\Services\Payments\PaymentManager::class)
            ->payouts($escrow->payout_driver)->supportsPartialRefund();
    }

    /** Called when the host scans the guest's QR code. */
    public function checkIn(Booking $booking, User $host, string $code): Booking
    {
        $this->assertStatus($booking, BookingStatus::Confirmed);

        if (! hash_equals((string) $booking->check_in_code_hash, hash_hmac('sha256', $code, config('app.key')))) {
            throw new EscrowException('Invalid check-in code.', 'INVALID_CHECK_IN_CODE', 422);
        }
        if (now()->lt($booking->scheduled_arrival_at->copy()->subHours(12))) {
            throw new EscrowException('Check-in opens 12 hours before arrival.', 'CHECK_IN_TOO_EARLY', 409);
        }

        $this->escrow->recordCheckIn($booking, 'qr_scan', $host);

        return $booking->refresh();
    }

    /**
     * The guest's check-in code. One per booking: showing it again (in the app,
     * on the website, after a refresh) returns the same code, so a QR already
     * on screen keeps working. Kept encrypted to show again; checked by its HMAC.
     */
    public function issueCheckInCode(Booking $booking): string
    {
        $this->assertStatus($booking, BookingStatus::Confirmed);

        $existing = $booking->check_in_code_encrypted;
        if ($existing && hash_equals((string) $booking->check_in_code_hash, hash_hmac('sha256', $existing, config('app.key')))) {
            return $existing;
        }

        $code = Str::upper(Str::random(10));
        $booking->forceFill([
            'check_in_code_hash' => hash_hmac('sha256', $code, config('app.key')),
            'check_in_code_encrypted' => $code,
        ])->save();

        return $code;
    }

    private function assertBookable(User $customer, Listing $listing, CarbonImmutable $in, CarbonImmutable $out, int $guests, ?ListingUnit $unit = null): void
    {
        $nights = (int) $in->diffInDays($out);

        $error = match (true) {
            $listing->status !== ListingStatus::Approved => 'This listing is not available.',
            $listing->host_id === $customer->id => 'You cannot book your own listing.',
            $in->lt(CarbonImmutable::today($listing->timezone)) => 'Check-in cannot be in the past.',
            $guests < 1 || $guests > ($unit?->max_guests ?? $listing->max_guests)
                => 'This '.($unit ? 'room' : 'stay').' allows up to '.($unit?->max_guests ?? $listing->max_guests).' guests.',
            $nights < $listing->min_nights => "Minimum stay is {$listing->min_nights} nights.",
            $nights > $listing->max_nights => "Maximum stay is {$listing->max_nights} nights.",

            // Weekday rules. Stored as ISO numbers; empty means any day.
            ! $this->dayAllowed($listing->arrival_days, $in)
                => 'This place can only be arrived at on '.$listing->arrivalDayNames().'.',
            ! $this->dayAllowed($listing->departure_days, $out)
                => 'This place can only be left on '.$listing->departureDayNames().'.',
            default => null,
        };

        if ($error !== null) {
            throw new EscrowException($error, 'BOOKING_INVALID', 422);
        }
    }

    /**
     * A listing with rooms is booked by room, and a room must belong to it.
     * Throws rather than guess: silently picking a room would charge the wrong price.
     */
    private function resolveUnit(Listing $listing, ?int $unitId): ?ListingUnit
    {
        $hasUnits = $listing->hasUnits();

        if ($unitId === null) {
            if ($hasUnits) {
                throw new EscrowException('Choose a room to book.', 'UNIT_REQUIRED', 422);
            }

            return null;
        }

        $unit = $listing->units()->active()->whereKey($unitId)->first();

        if ($unit === null) {
            throw new EscrowException('That room is not available at this place.', 'UNIT_INVALID', 422);
        }

        return $unit;
    }

    /** @param list<int>|null $days ISO weekday numbers, 1 = Monday */
    private function dayAllowed(?array $days, CarbonImmutable $date): bool
    {
        return empty($days) || in_array($date->dayOfWeekIso, $days, true);
    }

    private function assertStatus(Booking $booking, BookingStatus $expected): void
    {
        if ($booking->status !== $expected) {
            throw new EscrowException(
                "Booking is {$booking->status->value}, expected {$expected->value}.",
                'BOOKING_STATE_CONFLICT',
                409,
            );
        }
    }
}
