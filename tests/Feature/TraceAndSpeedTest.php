<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Widgets\SlowPages;
use App\Support\PageSpeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Every request carries an ID, and page times add up to a P95. */
class TraceAndSpeedTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_each_request_gets_its_own_id_in_the_header_and_the_log_context(): void
    {
        $first = $this->get('/help')->assertOk()->headers->get('X-Request-Id');
        $this->assertSame($first, Context::get('request_id'));

        $second = $this->getJson('/api/v1/listings')->assertOk()->headers->get('X-Request-Id');
        $this->assertTrue(\Illuminate\Support\Str::isUuid($first) && \Illuminate\Support\Str::isUuid($second));
        $this->assertNotSame($first, $second);
    }

    public function test_the_error_page_shows_the_same_id_and_no_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/_boom', fn () => throw new RuntimeException('secret detail'));

        $response = $this->get('/_boom')->assertStatus(500)->assertDontSee('secret detail');
        $response->assertSee($response->headers->get('X-Request-Id'));
    }

    public function test_visits_are_counted_per_route_not_per_address(): void
    {
        $this->get('/help');
        $this->get('/help?x=1');

        $this->assertSame(2, (int) DB::table('page_speeds')->where('route', 'GET /help')->sum('hits'));
    }

    public function test_p95_ignores_the_rare_slow_visit_but_not_a_common_one(): void
    {
        foreach (range(1, 96) as $i) {
            PageSpeed::record('GET /steady', 90);
        }
        foreach (range(1, 4) as $i) {
            PageSpeed::record('GET /steady', 4000);
        }
        foreach (range(1, 9) as $i) {
            PageSpeed::record('GET /often-slow', 90);
        }
        PageSpeed::record('GET /often-slow', 4000);

        $this->assertSame([
            ['route' => 'GET /often-slow', 'hits' => 10, 'p95' => 5000],
            ['route' => 'GET /steady', 'hits' => 100, 'p95' => 100],
        ], PageSpeed::slowest());

        $this->travel(8)->days();
        $this->assertSame([], PageSpeed::slowest());
        $this->travel(30)->days();
        PageSpeed::prune();
        $this->assertDatabaseCount('page_speeds', 0);
    }

    public function test_a_page_still_opens_if_timing_cannot_be_saved(): void
    {
        Schema::drop('page_speeds');

        $this->get('/help')->assertOk();
    }

    public function test_admins_see_the_slowest_pages(): void
    {
        PageSpeed::record('GET /help', 1500);
        $this->actingAs($this->makeUser([], UserRole::Admin));

        Livewire::test(SlowPages::class)->assertSee('GET /help')->assertSee('2 s');
    }
}
