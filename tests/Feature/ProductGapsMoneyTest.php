<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Services\BookingService;
use App\Services\Deposits\DepositService;
use App\Services\Escrow\PricingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Extra-guest fees, the charged deposit, rooms and cancellation tiers, against a real (SQLite) schema. */
final class ProductGapsMoneyTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'razorpayx']);
        $this->fakeRazorpay();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function in(string $days): CarbonImmutable
    {
        return CarbonImmutable::parse($days);
    }

    /** Books, pays and has the host approve. Returns the confirmed booking. */
    private function confirmedBooking(array $listingAttrs = [], string $checkIn = '2026-12-20', string $checkOut = '2026-12-23', int $guests = 2, ?int $unitId = null): Booking
    {
        $host = $this->makeHost();
        $guest = $this->makeUser();
        $listing = $this->makeListing($host, $listingAttrs);

        return $this->bookAndConfirm($guest, $listing, $checkIn, $checkOut, $guests, $unitId);
    }

    private function bookAndConfirm($guest, $listing, string $checkIn, string $checkOut, int $guests, ?int $unitId = null): Booking
    {
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($guest, $listing, $this->in($checkIn), $this->in($checkOut), $guests, $unitId)['booking'];
        $escrow = $booking->escrowTransaction;

        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));

        return $svc->approve($booking->refresh(), $listing->host)->load('escrowTransaction');
    }

    public function test_quote_adds_extra_guest_fee_and_deposit_and_keeps_the_split_invariant(): void
    {
        $listing = $this->makeListing($this->makeHost(), [
            'base_guests' => 2, 'extra_guest_fee_minor' => 50_000, 'security_deposit_minor' => 200_000,
        ]);

        $q = app(PricingService::class)->quote($listing, $this->in('2026-12-20'), $this->in('2026-12-23'), guests: 4);

        $this->assertSame(2, $q->extraGuests);
        $this->assertSame(2 * 50_000 * 3, $q->extraGuestFeeMinor);                  // 2 extra guests, 3 nights
        $base = 3 * 400_000 + 300_000 + 100_000;                                     // nights + extra guests + cleaning
        $fee = intdiv($base * Settings::get('guest_service_fee_bps') + 5_000, 10_000);
        $this->assertSame($fee, $q->guestServiceFeeMinor);                           // the fee is on the base, not on the deposit
        $this->assertSame($base + $fee + 200_000, $q->totalMinor);
        $this->assertSame(
            $q->totalMinor,
            $q->guestServiceFeeMinor + $q->platformCommissionMinor + $q->hostPayoutMinor + $q->securityDepositMinor,
        );
    }

    public function test_no_extra_guest_charge_within_the_included_guests_or_without_setup(): void
    {
        $listing = $this->makeListing($this->makeHost(), ['base_guests' => 3, 'extra_guest_fee_minor' => 50_000]);
        $q = app(PricingService::class)->quote($listing, $this->in('2026-12-20'), $this->in('2026-12-22'), guests: 3);
        $this->assertSame(0, $q->extraGuestFeeMinor);

        $plain = $this->makeListing($this->makeHost());
        $this->assertSame(0, app(PricingService::class)->quote($plain, $this->in('2026-12-20'), $this->in('2026-12-22'), guests: 6)->extraGuestFeeMinor);
    }

    public function test_the_deposit_is_part_of_the_payment_but_not_of_the_host_payout(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $e = $booking->escrowTransaction;

        $this->assertSame(250_000, $e->deposit_minor);
        $this->assertSame('held', $e->deposit_status);
        $this->assertSame(250_000, $booking->security_deposit_minor);
        $this->assertSame($e->gross_amount_minor, $e->guest_service_fee_minor + $e->platform_commission_minor + $e->host_payout_minor + $e->deposit_minor);
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->status);
    }

    public function test_a_deposit_comes_back_after_the_claim_window_and_not_before(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $deposits = app(DepositService::class);

        $this->assertSame(['returned' => 0, 'failed' => 0], $deposits->returnDue());   // stay has not happened

        CarbonImmutable::setTestNow('2026-12-24 12:00:00');                               // a day after check-out
        $this->assertSame(0, $deposits->returnDue()['returned']);                         // window still open (48h)

        CarbonImmutable::setTestNow('2026-12-26 12:00:00');
        $this->assertSame(1, $deposits->returnDue()['returned']);
        $this->assertSame(0, $deposits->returnDue()['returned'], 'must not return twice');

        $e = $booking->escrowTransaction->refresh();
        $this->assertSame('returned', $e->deposit_status);
        $this->assertSame(250_000, $e->deposit_returned_minor);
        $this->assertSame([250_000], array_column($this->refundCalls(), 'amount'));
    }

    public function test_a_host_claim_stops_the_automatic_return_and_the_admin_splits_it(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $host = $booking->host;
        $deposits = app(DepositService::class);

        CarbonImmutable::setTestNow('2026-12-24 12:00:00');
        $deposits->claim($booking->refresh()->load('escrowTransaction', 'listing', 'customer'), $host, 100_000, 'The wardrobe door was torn off its hinges.');

        CarbonImmutable::setTestNow('2026-12-30 12:00:00');
        $this->assertSame(0, $deposits->returnDue()['returned'], 'a claimed deposit is not auto-returned');

        $admin = $this->makeUser([], \App\Enums\UserRole::Admin);
        $e = $deposits->resolve($booking->escrowTransaction->refresh(), $admin, 60_000, 'Photos show real damage; repair quote ₹600.');

        $this->assertSame('settled', $e->deposit_status);
        $this->assertSame(190_000, $e->deposit_returned_minor);
        $this->assertSame(60_000, $e->deposit_awarded_minor);
        $this->assertSame([190_000], array_column($this->refundCalls(), 'amount'));
        $this->assertNull($e->deposit_award_paid_at, 'an award is never paid to the host automatically');
    }

    public function test_claims_are_validated(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $deposits = app(DepositService::class);
        $load = fn () => $booking->refresh()->load('escrowTransaction', 'listing', 'customer');

        CarbonImmutable::setTestNow('2026-12-24 12:00:00');

        foreach ([[300_000, 'The wardrobe door was torn off its hinges.'], [50, 'The wardrobe door was torn off its hinges.'], [100_000, 'broken']] as [$amount, $why]) {
            try {
                $deposits->claim($load(), $booking->host, $amount, $why);
                $this->fail('claim should have been refused');
            } catch (EscrowException $e) {
                $this->assertSame('DEPOSIT_CLAIM_INVALID', $e->errorCode);
            }
        }

        $stranger = $this->makeHost();
        $this->expectException(EscrowException::class);
        $deposits->claim($load(), $stranger, 100_000, 'The wardrobe door was torn off its hinges.');
    }

    public function test_a_full_refund_after_the_deposit_was_returned_does_not_refund_it_twice(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $e = $booking->escrowTransaction;
        $deposits = app(DepositService::class);

        $deposits->returnHeld($e);
        $gross = $e->refresh()->gross_amount_minor;

        app(\App\Services\Escrow\EscrowService::class)->refund($e->refresh(), 'goodwill');

        $this->assertSame([250_000, $gross - 250_000], array_column($this->refundCalls(), 'amount'));
        $this->assertSame($gross, $e->refresh()->refunded_amount_minor);
    }

    public function test_the_original_policy_still_refunds_everything(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 100_000]);
        $gross = $booking->escrowTransaction->gross_amount_minor;

        $cancelled = app(BookingService::class)->cancelByCustomer($booking, $booking->customer, 'plans changed');

        $this->assertSame(BookingStatus::Cancelled, $cancelled->status);
        $this->assertSame($gross, $cancelled->cancellation_refund_minor);
        $this->assertSame(EscrowStatus::RefundedToCustomer, $booking->escrowTransaction->refresh()->status);
    }

    public function test_a_moderate_policy_cancelled_late_refunds_half_the_stay_and_the_whole_deposit(): void
    {
        $booking = $this->confirmedBooking(['cancellation_policy' => 'moderate', 'security_deposit_minor' => 100_000], '2026-12-04', '2026-12-06');
        // 3 days before arrival: between 48h and 120h, so half the stay comes back.
        $e = $booking->escrowTransaction;
        $stay = $e->gross_amount_minor - $e->deposit_minor - $e->guest_service_fee_minor;
        $payoutBefore = $e->host_payout_minor;

        $cancelled = app(BookingService::class)->cancelByCustomer($booking, $booking->customer, 'plans changed');

        $half = intdiv($stay * 5_000 + 5_000, 10_000);
        $this->assertSame($half + 100_000, $cancelled->cancellation_refund_minor);
        $this->assertSame([$half, 100_000], array_column($this->refundCalls(), 'amount'));

        $e->refresh();
        $this->assertSame($payoutBefore - $half, $e->payableToHostMinor(), 'the host keeps the other half');
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->status);
        $this->assertTrue($e->release_eligible_at->lte(now()->addHours(24)), 'the host payout countdown starts at cancellation');
        $this->assertSame(0, $booking->nights()->count(), 'the dates go back on sale');
        $this->assertSame('returned', $e->deposit_status);
    }

    public function test_a_strict_policy_inside_a_week_refunds_none_of_the_stay_but_still_the_deposit(): void
    {
        $booking = $this->confirmedBooking(['cancellation_policy' => 'strict', 'security_deposit_minor' => 100_000], '2026-12-04', '2026-12-06');

        $cancelled = app(BookingService::class)->cancelByCustomer($booking, $booking->customer, null);

        $this->assertSame(100_000, $cancelled->cancellation_refund_minor);
        $this->assertSame([100_000], array_column($this->refundCalls(), 'amount'));
        $this->assertSame(EscrowStatus::HeldInEscrow, $booking->escrowTransaction->refresh()->status);
    }

    public function test_a_flexible_policy_cancelled_early_is_a_full_refund(): void
    {
        $booking = $this->confirmedBooking(['cancellation_policy' => 'flexible'], '2026-12-20', '2026-12-22');

        app(BookingService::class)->cancelByCustomer($booking, $booking->customer, null);

        $this->assertSame(EscrowStatus::RefundedToCustomer, $booking->escrowTransaction->refresh()->status);
    }

    public function test_a_booking_cancelled_with_a_part_refund_stays_cancelled_when_the_host_is_paid(): void
    {
        $booking = $this->confirmedBooking(['cancellation_policy' => 'moderate'], '2026-12-04', '2026-12-06');
        app(BookingService::class)->cancelByCustomer($booking, $booking->customer, null);
        $e = $booking->escrowTransaction->refresh();
        $e->forceFill(['status' => EscrowStatus::PayoutProcessing, 'payout_reference' => 'pout_1'])->save();
        $sync = fn (string $state) => app(\App\Services\Escrow\EscrowService::class)
            ->syncPayout($e->refresh(), new \App\Services\Payments\Data\PayoutResult(state: $state, reference: 'pout_1'));

        $sync('processed');
        $this->assertSame(EscrowStatus::ReleasedToHost, $e->refresh()->status, 'the host still gets their share');
        $this->assertSame(BookingStatus::Cancelled, $booking->refresh()->status);
        $this->travelTo('2026-12-08 12:00:00');
        $this->assertFalse(app(\App\Services\Reviews\ReviewService::class)->canReview($booking, $booking->customer));

        $sync('failed');   // the bank sends the payout back
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->refresh()->status);
        $this->assertSame(BookingStatus::Cancelled, $booking->refresh()->status);
    }

    // ── rooms ───────────────────────────────────────────────────────────────

    public function test_a_property_with_rooms_must_be_booked_by_room(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $this->makeUnit($listing, 'Garden room');

        try {
            app(BookingService::class)->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-22'), 2);
            $this->fail('should require a room');
        } catch (EscrowException $e) {
            $this->assertSame('UNIT_REQUIRED', $e->errorCode);
        }
    }

    public function test_two_guests_can_book_different_rooms_on_the_same_nights_but_not_the_same_room(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Garden room');
        $b = $this->makeUnit($listing, 'Hill room', ['nightly_price_minor' => 600_000]);
        $svc = app(BookingService::class);

        $first = $svc->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-23'), 2, $a->id)['booking'];
        $second = $svc->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-23'), 2, $b->id)['booking'];

        $this->assertSame(400_000, $first->nightly_rate_minor);
        $this->assertSame(600_000, $second->nightly_rate_minor, 'a room can have its own price');

        $this->expectException(EscrowException::class);
        $svc->createRequest($this->makeUser(), $listing, $this->in('2026-12-22'), $this->in('2026-12-24'), 2, $a->id);   // overlaps night of the 22nd
    }

    public function test_a_whole_property_block_stops_every_room(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Garden room');
        \App\Models\ListingNight::query()->create([
            'listing_id' => $listing->id, 'unit_id' => 0, 'night' => '2026-12-21', 'source' => 'host_block',
        ]);

        $this->expectException(EscrowException::class);
        app(BookingService::class)->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-23'), 2, $a->id);
    }

    public function test_search_availability_counts_a_property_free_while_one_room_is_free(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Garden room');
        $b = $this->makeUnit($listing, 'Hill room');
        $svc = app(BookingService::class);

        $free = fn () => \App\Models\Listing::query()->whereKey($listing->id)->availableBetween('2026-12-20', '2026-12-23')->exists();

        $this->assertTrue($free());
        $svc->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-23'), 2, $a->id);
        $this->assertTrue($free(), 'the other room is still free');
        $svc->createRequest($this->makeUser(), $listing, $this->in('2026-12-21'), $this->in('2026-12-22'), 2, $b->id);
        $this->assertFalse($free(), 'every room now has a taken night');
    }

    public function test_room_guest_limit_is_enforced(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Small room', ['max_guests' => 2]);

        $this->expectException(EscrowException::class);
        app(BookingService::class)->createRequest($this->makeUser(), $listing, $this->in('2026-12-20'), $this->in('2026-12-22'), 3, $a->id);
    }
}
