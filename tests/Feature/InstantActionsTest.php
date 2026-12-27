<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CalendarFeed;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\PricingRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Buttons that change on screen at once need the server to answer with the real state, or a reason. */
class InstantActionsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $host;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->host = $this->makeHost();
        $this->listing = $this->makeListing($this->host);
    }

    public function test_every_page_with_hearts_can_save(): void
    {
        $guest = $this->makeUser();
        $this->actingAs($guest);
        $url = route('wishlist.toggle', $this->listing);

        $this->postJson($url)->assertOk()->assertExactJson(['saved' => true]);

        foreach ([route('home'), route('stays.show', $this->listing), route('wishlist')] as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('data-url="'.$url.'"', $html, $page);
            $this->assertSame(1, substr_count($html, "querySelectorAll('.wishlist')"), $page);
        }

        $this->postJson($url)->assertOk()->assertExactJson(['saved' => false]);
    }

    public function test_a_night_is_blocked_and_opened(): void
    {
        $night = ['night' => now()->addDays(5)->toDateString()];
        $this->actingAs($this->host);
        $url = route('host.calendar.toggle', $this->listing);

        $this->postJson($url, $night)->assertOk()->assertExactJson(['blocked' => true]);
        $this->postJson($url, $night)->assertOk()->assertExactJson(['blocked' => false]);
        $this->assertSame(0, ListingNight::query()->count());
    }

    public function test_an_old_page_cannot_release_a_reservation_or_a_booking(): void
    {
        $night = now()->addDays(5)->toDateString();
        $this->actingAs($this->host);

        foreach (['manual', 'booking', 'ical', 'preparation'] as $source) {
            ListingNight::query()->delete();
            ListingNight::query()->create(['listing_id' => $this->listing->id, 'night' => $night, 'source' => $source]);

            $this->postJson(route('host.calendar.toggle', $this->listing), ['night' => $night])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'That night has changed since you opened this page. Refresh to see it.');
            $this->assertSame(1, ListingNight::query()->count(), $source);
        }

        // The page's own "release" button still works.
        ListingNight::query()->update(['source' => 'manual']);
        $this->post(route('host.calendar.toggle', $this->listing), ['night' => $night])->assertRedirect();
        $this->assertSame(0, ListingNight::query()->count());
    }

    public function test_a_price_rule_and_a_calendar_answer_with_their_new_state(): void
    {
        $this->actingAs($this->host);

        $this->post(route('host.pricing.store', $this->listing), ['name' => 'Weekends', 'rule_type' => 'weekend', 'percent' => 10]);
        $rule = PricingRule::query()->firstOrFail();
        $this->postJson(route('host.pricing.toggle', [$this->listing, $rule]))->assertOk()->assertExactJson(['active' => false]);
        $this->postJson(route('host.pricing.toggle', [$this->listing, $rule]))->assertOk()->assertExactJson(['active' => true]);

        $feed = CalendarFeed::query()->forceCreate(['listing_id' => $this->listing->id, 'name' => 'Airbnb',
            'url' => 'https://example.com/a.ics', 'sync_interval_minutes' => 60]);
        $this->postJson(route('host.calendar.interval', $feed), ['sync_interval_minutes' => 180])->assertOk();
        $this->assertSame(180, $feed->refresh()->sync_interval_minutes);
        $this->postJson(route('host.calendar.interval', $feed), ['sync_interval_minutes' => 7])->assertUnprocessable();
        $this->assertSame(180, $feed->refresh()->sync_interval_minutes);
    }
}
