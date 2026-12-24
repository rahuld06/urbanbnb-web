<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\ListingNight;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Rooms bookable through the API, payment retry, and the grievance officer page. */
final class LaunchBlockersTest extends TestCase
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

    // ── Rooms ──

    public function test_the_app_api_lists_rooms_and_books_one(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Room A');
        $this->makeUnit($listing, 'Room B');
        Sanctum::actingAs($guest = $this->makeUser(), ['*']);

        $this->getJson("/api/v1/listings/{$listing->public_id}")->assertOk()
            ->assertJsonCount(2, 'data.units')->assertJsonPath('data.units.0.name', 'Room A');

        $this->getJson("/api/v1/listings/{$listing->public_id}/quote?check_in=2026-12-20&check_out=2026-12-22&unit_id={$a->id}&guests=2")
            ->assertOk()->assertJsonPath('available', true)->assertJsonPath('unit_id', $a->id);

        $this->postJson('/api/v1/customer/bookings', [
            'listing_id' => $listing->public_id, 'check_in' => '2026-12-20', 'check_out' => '2026-12-22',
            'guests' => 2, 'unit_id' => $a->id,
        ])->assertCreated();

        $this->assertSame($a->id, Booking::query()->where('customer_id', $guest->id)->value('unit_id'));
    }

    public function test_a_room_quote_says_unavailable_when_that_room_is_taken_and_availability_is_per_room(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $a = $this->makeUnit($listing, 'Room A');
        $b = $this->makeUnit($listing, 'Room B');
        ListingNight::query()->insert(['listing_id' => $listing->id, 'unit_id' => $a->id, 'night' => '2026-12-20',
            'source' => 'host_block', 'created_at' => now(), 'updated_at' => now()]);

        $quote = fn ($unit) => $this->getJson("/api/v1/listings/{$listing->public_id}/quote?check_in=2026-12-20&check_out=2026-12-21&unit_id={$unit->id}");
        $quote($a)->assertJsonPath('available', false);
        $quote($b)->assertJsonPath('available', true);

        $nights = fn (string $q) => $this->getJson("/api/v1/listings/{$listing->public_id}/availability?from=2026-12-01&to=2026-12-31{$q}")->json('unavailable');
        $this->assertSame([], $nights(''), 'Room B is free, so the property is not greyed out');
        $this->assertSame(['2026-12-20'], $nights("&unit_id={$a->id}"));
        $this->assertSame([], $nights("&unit_id={$b->id}"));
    }

    // ── Payment retry ──

    public function test_an_unpaid_booking_reopens_the_same_order_instead_of_clashing_with_its_own_hold(): void
    {
        $listing = $this->makeListing($this->makeHost());
        Sanctum::actingAs($guest = $this->makeUser(), ['*']);
        $body = ['listing_id' => $listing->public_id, 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2];

        $first = $this->postJson('/api/v1/customer/bookings', $body)->assertCreated();
        $reference = $first->json('booking.data.reference') ?? $first->json('booking.reference');

        // The old app path: a second booking for the same dates fails.
        $this->postJson('/api/v1/customer/bookings', $body)->assertStatus(409);

        $this->postJson("/api/v1/customer/bookings/{$reference}/payment")->assertOk()
            ->assertJsonPath('payment.order_id', $first->json('payment.order_id'))
            ->assertJsonPath('payment.amount', $first->json('payment.amount'));
        $this->assertCount(1, Http::recorded(fn ($r) => str_ends_with($r->url(), '/orders')), 'no new Razorpay order');
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_payment_cannot_be_reopened_late_by_someone_else_or_once_paid_for(): void
    {
        $listing = $this->makeListing($this->makeHost());
        Sanctum::actingAs($guest = $this->makeUser(), ['*']);
        $res = $this->postJson('/api/v1/customer/bookings', ['listing_id' => $listing->public_id,
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2])->assertCreated();
        $booking = Booking::query()->firstOrFail();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->makeUser(), ['*']);
        $this->postJson("/api/v1/customer/bookings/{$booking->reference}/payment")->assertForbidden();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($guest, ['*']);
        CarbonImmutable::setTestNow('2026-12-01 10:26:00');
        $this->postJson("/api/v1/customer/bookings/{$booking->reference}/payment")
            ->assertStatus(409)->assertJsonPath('code', 'PAYMENT_NOT_PENDING');

        CarbonImmutable::setTestNow('2026-12-01 10:05:00');
        $booking->forceFill(['status' => BookingStatus::Requested])->save();
        $this->postJson("/api/v1/customer/bookings/{$booking->reference}/payment")->assertStatus(409);
    }

    public function test_the_web_checkout_page_reopens_payment_after_its_session_is_gone(): void
    {
        $listing = $this->makeListing($this->makeHost());
        Sanctum::actingAs($guest = $this->makeUser(), ['*']);
        $this->postJson('/api/v1/customer/bookings', ['listing_id' => $listing->public_id,
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2])->assertCreated();
        $booking = Booking::query()->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->actingAs($guest)->get(route('checkout.show', $booking))->assertOk()->assertSee('order_test_1');
    }

    // ── Grievance officer ──

    public function test_the_grievance_officer_page_shows_the_officer_and_is_linked_from_the_footer(): void
    {
        config(['company.grievance' => ['name' => 'Asha Rao', 'designation' => 'Grievance Officer',
            'email' => 'grievance@example.test', 'phone' => '+91 80 0000 0000']]);

        $this->get('/grievance-officer')->assertOk()
            ->assertSee('Asha Rao')->assertSee('grievance@example.test')->assertSee(config('company.legal_name'));
        $this->get('/help')->assertSee(route('grievance'), false);
    }

    public function test_without_an_officer_the_page_says_so_and_points_at_support(): void
    {
        config(['company.grievance' => ['name' => null, 'designation' => 'Grievance Officer', 'email' => null, 'phone' => null]]);

        $this->get('/grievance-officer')->assertOk()->assertSee('has not been named yet');
    }
}
