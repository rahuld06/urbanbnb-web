<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The drawn banner on the home page, and the page's single main heading. */
class HomeBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_banner_shows_a_morning_and_an_evening_scene_that_exist(): void
    {
        $page = $this->get('/')->assertOk();

        foreach (['home-morning.svg', 'home-evening.svg'] as $scene) {
            $page->assertSee($scene, false);
            $this->assertFileExists(public_path($scene));
        }
    }

    public function test_the_page_has_one_main_heading_with_and_without_the_banner(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $results = $this->get('/?guests=2')->assertOk()->assertDontSee('home-scene', false)->getContent();

        $this->assertSame(1, substr_count($home, '<h1'));
        $this->assertSame(1, substr_count($results, '<h1'));
    }
}
