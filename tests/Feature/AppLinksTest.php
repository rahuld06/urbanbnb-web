<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_app_is_coming_soon_until_it_is_on_google_play(): void
    {
        config(['apps.guest.on_play' => false, 'apps.host.on_play' => false]);
        $this->get('/help')->assertOk()
            ->assertSee('For guests · Coming soon to Google Play')
            ->assertSee('For hosts · Coming soon to Google Play')
            ->assertDontSee('play.google.com/store');

        config(['apps.guest.on_play' => true]);
        $this->get('/help')->assertOk()
            ->assertSee('https://play.google.com/store/apps/details?id=in.urbanbnb.guest', false)
            ->assertSee('For guests · Get it on Google Play')
            ->assertSee('For hosts · Coming soon to Google Play')
            ->assertDontSee('details?id=in.urbanbnb.host', false);
    }
}
