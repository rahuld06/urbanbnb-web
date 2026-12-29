<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The homepage invites owners while no stay is live, instead of showing an empty search. */
final class NoStaysYetTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_with_no_stays_the_homepage_invites_owners(): void
    {
        foreach (['/', '/?city=Shillong'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('New stays in the Northeast are coming soon')
                ->assertSee('List your place')
                ->assertDontSee('Showing 0')
                ->assertDontSee('No stays match your search')
                ->assertDontSee('across India')
                ->assertDontSee('id="map-toggle"', false);
        }
    }

    public function test_the_message_goes_once_a_stay_is_live(): void
    {
        $this->makeListing($this->makeHost());

        $this->get('/')->assertSee('Showing 1 of 1')->assertSee('across India')->assertSee('id="map-toggle"', false)
            ->assertDontSee('New stays in the Northeast are coming soon');
        $this->get('/?city=Nowhere')->assertSee('No stays match your search')->assertDontSee('New stays in the Northeast');
    }
}
