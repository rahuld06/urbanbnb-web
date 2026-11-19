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
    ) {}

    /**
     * Holds the nights, snapshots the price and opens a manual-capture checkout
     * with the configured gateway (Razorpay by default).
     *
     * @return array{booking: Booking, checkout: array<string, mixed>}
     */
    public function createRequest(User $customer, Listing $listing, CarbonImmutable $checkIn, CarbonImmutable $checkOut, int $guests): array
    {
        $this->assertBookable($customer, $listing, $checkIn, $checkOut, $guests);
        $quote = $this->pricing->quote($listing, $checkIn, $checkOut);

        try {
            $booking = DB::transaction(function () use ($customer, $listing, $checkIn, $checkOut, $guests, $quote) {
                $booking = Booking::query()->forceCreate([
                    'reference' => 'UB-'.Str::upper(Str::random(8)),
                    'customer_id' => $customer->id,
                    'listing_id' => $listing->id,
                    'host_id' => $listing->host_id,
                    'check_in_date' => $checkIn->toDateString(),
                    'check_out_date' => $checkOut->toDateString(),
                    'nights' => $quote->nights,
                    'guests_count' => $guests,
                    'currency' => $quote->currency,
                    'nightly_rate_minor' => $quote->nightlyRateMinor,
                    'subtotal_minor' => $quote->subtotalMinor,
                    'cleaning_fee_minor' => $quote->cleaningFeeMinor,
                    'guest_service_fee_minor' => $quote->guestServiceFeeMinor,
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

    /** Guest cancellation. Design promise: 100% refundable before verified check-in. */
    public function cancelByCustomer(Booking $booking, User $customer, ?string $reason): Booking
    {
        $escrow = $booking->escrowTransaction;

        match ($booking->status) {
            BookingStatus::PendingPayment, BookingStatus::Requested => $this->escrow->void($escrow, 'guest_cancelled', $customer),
            BookingStatus::Confirmed => $this->escrow->refund($escrow, 'guest_cancelled_before_arrival', $customer),
            default => throw new EscrowException('This booking can no longer be cancelled. Open a dispute instead.', 'NOT_CANCELLABLE', 409),
        };

        $booking->forceFill([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $customer->id,
            'cancellation_reason' => $reason,
        ])->save();

        return $booking;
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

    /** Issues a one-time QR payload for the guest; only its HMAC is stored. */
    public function issueCheckInCode(Booking $booking): string
    {
        $this->assertStatus($booking, BookingStatus::Confirmed);
        $code = Str::upper(Str::random(10));
        $booking->forceFill(['check_in_code_hash' => hash_hmac('sha256', $code, config('app.key'))])->save();

        return $code;
    }

    private function assertBookable(User $customer, Listing $listing, CarbonImmutable $in, CarbonImmutable $out, int $guests): void
    {
        $nights = (int) $in->diffInDays($out);

        $error = match (true) {
            $listing->status !== ListingStatus::Approved => 'This listing is not available.',
            $listing->host_id === $customer->id => 'You cannot book your own listing.',
            $in->lt(CarbonImmutable::today($listing->timezone)) => 'Check-in cannot be in the past.',
            $guests < 1 || $guests > $listing->max_guests => "This stay allows up to {$listing->max_guests} guests.",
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
