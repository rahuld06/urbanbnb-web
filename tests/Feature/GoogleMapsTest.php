<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Google Maps on the website when MAPS_GOOGLE_KEY is set; OpenStreetMap otherwise. */
final class GoogleMapsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_without_a_key_everything_stays_on_openstreetmap(): void
    {
        config(['maps.google_key' => null]);
        $listing = $this->makeListing($this->makeHost());

        $this->get('/')->assertOk()->assertSee('const GOOGLE_KEY = null', false);
        $this->get(route('stays.show', $listing))->assertOk()
            ->assertSee('openstreetmap.org/export/embed.html', false)
            ->assertDontSee('google.com/maps/embed', false);
    }

    public function test_with_a_key_the_search_map_stay_page_and_host_form_use_google(): void
    {
        config(['maps.google_key' => 'test-browser-key', 'maps.google_map_id' => 'test-map-id']);
        $listing = $this->makeListing($this->makeHost());

        $this->get('/')->assertOk()
            ->assertSee('const GOOGLE_KEY = "test-browser-key"', false)
            ->assertSee('const MAP_ID = "test-map-id"', false);

        // Stay page: Google's free Maps Embed, approximate area before booking.
        $this->get(route('stays.show', $listing))->assertOk()
            ->assertSee('https://www.google.com/maps/embed/v1/place?key=test-browser-key', false);

        // Host form: address search + pin are wired to the same key.
        $this->actingAs($this->makeUser())->get(route('host.apply.form'))->assertOk()
            ->assertSee('const GOOGLE_KEY = "test-browser-key"', false)
            ->assertSee('Find your property on Google Maps');
    }
}
