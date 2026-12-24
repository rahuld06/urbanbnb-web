<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\MessageThread;
use App\Models\Page;
use App\Notifications\BookingConfirmed;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\ArrivalGuide;
use App\Support\Company;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** On confirmation the guest gets house rules, guidebook, address, contact and the city guide. */
final class ArrivalGuideTest extends TestCase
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

    private function listing(): Listing
    {
        return $this->makeListing($this->makeHost(), [
            'house_rules' => 'Shoes off inside.', 'guidebook' => "Wi-Fi: Garden / pass-4821\nKey is in the blue box.",
        ]);
    }

    private function paidRequest(Listing $listing): Booking
    {
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing, CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));

        return $booking->refresh();
    }

    private function cityGuide(bool $published = true): Page
    {
        return Page::query()->create(['slug' => 'city-guide-shillong', 'title' => 'Shillong city guide', 'body' => '<p>Eat, see, get around.</p>',
            'footer_group' => 'none', 'position' => 50, 'is_published' => $published]);
    }

    public function test_the_guide_reaches_the_chat_only_once_the_booking_is_confirmed(): void
    {
        $page = $this->cityGuide();
        $booking = $this->paidRequest($listing = $this->listing());
        $this->assertDatabaseMissing('messages', ['is_system' => true]);

        app(BookingService::class)->approve($booking, $listing->host);

        $thread = MessageThread::query()->where('booking_id', $booking->id)->firstOrFail();
        $body = $thread->messages()->where('body', 'like', 'HOUSE RULES%')->sole()->body;
        foreach (['Check-in from 14:00, check-out by 11:00', 'No smoking', 'Shoes off inside.', 'pass-4821', $listing->fullAddress(),
            $listing->directionsUrl(true), Company::support()['phone'], route('page', $page)] as $expected) {
            $this->assertStringContainsString($expected, $body);
        }
        $this->assertSame(1, $thread->guest_unread);

        $this->actingAs($booking->customer)->get(route('messages.show', $thread))->assertOk()
            ->assertSee('Key is in the blue box.')->assertSee('href="'.route('page', $page).'"', false);
    }

    public function test_host_text_is_labelled_and_checked_for_off_platform_payment(): void
    {
        $booking = $this->paidRequest($listing = $this->makeListing($this->makeHost(), ['guidebook' => 'Pay me directly at host@okaxis']));
        app(BookingService::class)->approve($booking, $listing->host);

        $guide = MessageThread::query()->firstOrFail()->messages()->where('body', 'like', 'HOUSE RULES%')->sole();
        $this->assertStringContainsString('GUIDEBOOK (FROM YOUR HOST)', $guide->body);
        $this->assertContains('upi_id', $guide->flags);
    }

    public function test_parts_nobody_has_written_are_left_out(): void
    {
        $this->cityGuide(published: false);
        $booking = $this->paidRequest($listing = $this->makeListing($this->makeHost()));
        app(BookingService::class)->approve($booking, $listing->host);

        $body = MessageThread::query()->firstOrFail()->messages()->where('body', 'like', 'HOUSE RULES%')->sole()->body;
        $this->assertStringNotContainsString('GUIDEBOOK', $body);
        $this->assertStringNotContainsString('CITY GUIDE', $body);
        $this->assertStringContainsString('ADDRESS AND CONTACT', $body);
    }

    public function test_the_email_has_our_details_but_not_the_hosts_free_text(): void
    {
        $page = $this->cityGuide();
        $booking = $this->paidRequest($this->listing());
        $html = (string) (new BookingConfirmed($booking))->toMail($booking->customer)->render();

        foreach ([Company::support()['phone'], 'No smoking', route('page', $page), route('messages')] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('pass-4821', $html);
        $this->assertStringNotContainsString('Shoes off', $html);
    }

    public function test_the_guidebook_is_private_and_the_host_can_edit_it(): void
    {
        $listing = $this->listing();
        $this->get(route('stays.show', $listing))->assertOk()->assertDontSee('pass-4821');
        $this->getJson("/api/v1/listings/{$listing->public_id}")->assertOk()->assertJsonMissingPath('data.guidebook')->assertDontSee('pass-4821');

        $this->actingAs($listing->host)->put(route('host.listings.guidebook', $listing), ['guidebook' => 'New door code 77'])->assertRedirect();
        $this->assertSame('New door code 77', $listing->refresh()->guidebook);
        $this->get(route('host.listings.edit', $listing))->assertOk()->assertSee('New door code 77');

        $this->actingAs($this->makeHost())->put(route('host.listings.guidebook', $listing), ['guidebook' => 'x'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->makeUser(), ['*']);
        $this->getJson("/api/v1/listings/{$listing->public_id}")->assertDontSee('door code');
    }

    public function test_the_shillong_guide_is_seeded_as_a_draft_and_linked_once_published(): void
    {
        $this->artisan('db:seed', ['--class' => 'PageSeeder', '--force' => true])->assertSuccessful();
        $listing = $this->listing();
        $this->get('/city-guide-shillong')->assertNotFound();
        $this->assertNull(ArrivalGuide::cityGuide($listing));

        Page::query()->where('slug', 'city-guide-shillong')->sole()->update(['is_published' => true]);
        $this->get('/city-guide-shillong')->assertOk()->assertSee('Mawphlang Sacred Grove');
        $this->assertNotNull(ArrivalGuide::cityGuide($listing));
    }
}
