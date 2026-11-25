<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EscrowStatus;
use App\Models\Booking;
use App\Models\Invoice;
use App\Services\Billing\InvoiceService;
use App\Services\BookingService;
use App\Services\Escrow\PricingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * GST added on top of the guest's price (option C: GST on our fee + GST on the
 * stay by per-night value). The host still gets room price − 5%; UrbanBnB keeps
 * both 5% fees; the GST is collected separately and owed to the government.
 */
final class GstOnTopTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'razorpayx']);
        $this->fakeRazorpay();
        // The owner's flow: 5% from the guest, 5% from the host.
        Settings::set('guest_service_fee_bps', 500);
        Settings::set('commission_rate_bps', 500);
        Settings::set('fee_gst_bps', 1800);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function gstOn(): void
    {
        Settings::set('gst_on_top_enabled', 1);
    }

    private function quote(int $nightlyRupees, int $nights = 1)
    {
        $listing = $this->makeListing($this->makeHost(), ['nightly_price_minor' => $nightlyRupees * 100, 'cleaning_fee_minor' => 0]);

        return app(PricingService::class)->quote($listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-20')->addDays($nights), 1);
    }

    private function confirmedBooking(array $attrs, string $checkIn = '2026-12-20', string $checkOut = '2026-12-21'): Booking
    {
        $listing = $this->makeListing($this->makeHost(), $attrs);
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing, CarbonImmutable::parse($checkIn), CarbonImmutable::parse($checkOut), 2)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));

        return $svc->approve($booking->refresh(), $listing->host)->load('escrowTransaction', 'listing', 'customer', 'host');
    }

    public function test_switched_off_nothing_changes(): void
    {
        $q = $this->quote(1000);

        $this->assertSame(105_000, $q->totalMinor);           // ₹1,000 + 5% fee, no GST
        $this->assertSame(0, $q->taxMinor());
        $this->assertSame(95_000, $q->hostPayoutMinor);
        $this->assertSame(5_000, $q->platformCommissionMinor);
    }

    public function test_the_owners_example_rupees_1000_a_night(): void
    {
        $this->gstOn();
        $q = $this->quote(1000);

        $this->assertSame(5_000, $q->guestServiceFeeMinor);   // ₹50
        $this->assertSame(900, $q->feeGstMinor);              // 18% of ₹50 = ₹9
        $this->assertSame(0, $q->roomGstMinor);               // ₹1,000 a night: no room GST
        $this->assertSame(105_900, $q->totalMinor);           // guest pays ₹1,059
        $this->assertSame(95_000, $q->hostPayoutMinor);       // host still gets ₹950
        $this->assertSame(5_000, $q->platformCommissionMinor);
    }

    public function test_room_gst_follows_the_per_night_slabs(): void
    {
        $this->gstOn();

        $mid = $this->quote(2000);                            // ₹2,000 a night → 5%
        $this->assertSame(500, $mid->roomGstBps);
        $this->assertSame(10_000, $mid->roomGstMinor);        // ₹100
        $this->assertSame(1_800, $mid->feeGstMinor);          // 18% of ₹100
        $this->assertSame(221_800, $mid->totalMinor);         // ₹2,218
        $this->assertSame(190_000, $mid->hostPayoutMinor);

        $high = $this->quote(8000);                           // ₹8,000 a night → 18%
        $this->assertSame(1800, $high->roomGstBps);
        $this->assertSame(144_000, $high->roomGstMinor);

        $this->assertSame(0, PricingService::roomGstBps(100_000));     // exactly ₹1,000: exempt
        $this->assertSame(500, PricingService::roomGstBps(750_000));   // exactly ₹7,500: lower rate
        $this->assertSame(1800, PricingService::roomGstBps(750_001));

        // Rates are admin settings.
        Settings::set('gst_room_mid_bps', 1200);
        $this->assertSame(1200, PricingService::roomGstBps(200_000));
    }

    public function test_a_booking_stores_the_gst_and_the_money_still_adds_up(): void
    {
        $this->gstOn();
        $booking = $this->confirmedBooking(['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'security_deposit_minor' => 100_000]);
        $e = $booking->escrowTransaction;

        $this->assertSame(1_800, $booking->fee_gst_minor);
        $this->assertSame(10_000, $booking->room_gst_minor);
        $this->assertSame(500, $booking->room_gst_bps);
        $this->assertSame(11_800, $e->tax_minor);
        $this->assertSame(10_000, $e->room_gst_minor);
        $this->assertSame(321_800, $e->gross_amount_minor);  // ₹2,000 + ₹100 + ₹118 GST + ₹1,000 deposit
        $this->assertSame($e->gross_amount_minor,
            $e->guest_service_fee_minor + $e->platform_commission_minor + $e->host_payout_minor + $e->deposit_minor + $e->tax_minor);
        $this->assertSame(190_000, $e->host_payout_minor);
    }

    public function test_the_guest_invoice_lists_the_gst_separately(): void
    {
        $this->gstOn();
        $booking = $this->confirmedBooking(['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0]);

        $invoice = app(InvoiceService::class)->bookingInvoice($booking->refresh()) ?? Invoice::query()->where('booking_id', $booking->id)->firstOrFail();
        $lines = collect($invoice->lines)->pluck('amount_minor', 'description');

        $this->assertSame(1_800, $lines['GST on marketplace fee (18%)']);
        $this->assertSame(10_000, $lines->first(fn ($v, $k) => str_starts_with($k, 'GST on accommodation (5%)')));
        $this->assertArrayHasKey('Marketplace and escrow fee', $lines->all());
        $this->assertSame(1_800, $invoice->fee_tax_minor);
        $this->assertSame($booking->total_price_minor, $invoice->total_minor);
    }

    public function test_without_gst_on_top_the_fee_gst_is_worked_out_inside_the_fee(): void
    {
        $booking = $this->confirmedBooking(['nightly_price_minor' => 100_000, 'cleaning_fee_minor' => 0]);
        $invoice = app(InvoiceService::class)->bookingInvoice($booking->refresh()) ?? Invoice::query()->where('booking_id', $booking->id)->firstOrFail();

        // 18% inside ₹50 is ₹7.63, not ₹9.
        $this->assertSame(763, $invoice->fee_tax_minor);
    }

    public function test_a_partial_cancellation_hands_back_room_gst_without_touching_the_host(): void
    {
        $this->gstOn();
        // Moderate policy, cancelled 3 days before arrival: half the stay comes back.
        $booking = $this->confirmedBooking(['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'cancellation_policy' => 'moderate'],
            '2026-12-04', '2026-12-05');
        $e = $booking->escrowTransaction;
        $this->assertSame(10_000, $e->room_gst_minor);

        $preview = app(BookingService::class)->cancellationPreview($booking);
        $cancelled = app(BookingService::class)->cancelByCustomer($booking, $booking->customer, 'plans changed');

        // Half the ₹2,000 stay (₹1,000) + half the ₹100 room GST (₹50). Our fee and its GST stay.
        $this->assertSame(105_000, $cancelled->cancellation_refund_minor);
        $this->assertSame($preview['refund_minor'], $cancelled->cancellation_refund_minor, 'what the guest was shown is what they got');
        $this->assertSame([105_000], array_column($this->refundCalls(), 'amount'));

        $e->refresh();
        $this->assertSame(190_000 - 100_000, $e->payableToHostMinor(), 'the host loses only the refunded stay, not the GST');
        $this->assertSame(5_000, $e->tax_refunded_minor);
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->status);
    }

    public function test_a_full_refund_hands_back_all_the_gst(): void
    {
        $this->gstOn();
        $booking = $this->confirmedBooking(['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'cancellation_policy' => 'flexible']);

        app(BookingService::class)->cancelByCustomer($booking, $booking->customer, 'plans changed');

        $e = $booking->escrowTransaction->refresh();
        $this->assertSame(EscrowStatus::RefundedToCustomer, $e->status);
        $this->assertSame($e->tax_minor, $e->tax_refunded_minor);
        $this->assertSame([221_800], array_column($this->refundCalls(), 'amount'));
    }

    public function test_the_api_and_quote_show_the_gst(): void
    {
        $this->gstOn();
        $listing = $this->makeListing($this->makeHost(), ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0]);

        $this->getJson("/api/v1/listings/{$listing->public_id}/quote?check_in=2026-12-20&check_out=2026-12-21&guests=1")
            ->assertOk()
            ->assertJson(['fee_gst_minor' => 1_800, 'room_gst_minor' => 10_000, 'room_gst_rate_bps' => 500,
                'gst_minor' => 11_800, 'total_minor' => 221_800]);
    }
}
