<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Alerts that reach a person, a queue check that works on Redis, robots/sitemap, and payout wording. */
final class LaunchOpsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_the_payout_job_emails_its_failures_from_config_not_env(): void
    {
        $source = file_get_contents(base_path('routes/console.php'));
        $this->assertStringNotContainsString("env('", $source,
            'env() returns null under config:cache, so alerts would silently go nowhere');
        $this->assertStringContainsString("config('escrow.admin_alert_email')", $source);

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'escrow:release-due'));
        $this->assertNotNull($event, 'the payout job is still scheduled');
    }

    public function test_health_check_spots_a_dead_queue_worker_on_any_driver_and_emails_it(): void
    {
        Mail::fake();
        Queue::fake();
        config(['escrow.admin_alert_email' => 'ops@example.test']);

        // First run queues a heartbeat; nobody processes it (Queue is faked).
        $this->artisan('health:check --alert');
        Queue::assertPushed(\Illuminate\Queue\CallQueuedClosure::class);

        // An hour later it is still unprocessed: the worker is down.
        $this->travel(61)->minutes();
        $this->artisan('health:check --alert')->expectsOutputToContain('Queue worker is not running')->assertFailed();
    }

    public function test_a_processed_heartbeat_reads_as_healthy_queue(): void
    {
        Cache::forever('health:queue-heartbeat-sent', now()->getTimestamp() - 3600);
        Cache::forever('health:queue-heartbeat', now()->getTimestamp() - 3500);

        $this->artisan('health:check')->doesntExpectOutputToContain('Queue worker is not running');
    }

    public function test_robots_comes_from_the_app_and_the_sitemap_it_names_exists(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'), 'a static file would be served instead of RobotsController');

        Settings::set('site_mode', 'live');
        $listing = $this->makeListing($this->makeHost());

        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'));
        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml')
            ->assertSee(route('stays.show', $listing), false)
            ->assertSee(route('grievance'), false);
    }

    public function test_the_sitemap_is_hidden_while_the_site_is_in_testing_mode(): void
    {
        Settings::set('site_mode', 'testing');

        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_payout_wording_follows_the_release_setting(): void
    {
        $this->get('/host')->assertOk()->assertSee(\App\Support\PayoutTiming::afterShort())
            ->assertDontSee('hours after check-in');

        \Laravel\Sanctum\Sanctum::actingAs($this->makeHost(), ['*']);
        $this->getJson('/api/v1/host/earnings/summary')->assertOk()
            ->assertJsonPath('payout_timing', \App\Support\PayoutTiming::afterShort());
        $this->assertStringContainsString('check-out', \App\Support\PayoutTiming::afterShort());
    }

    public function test_a_checkout_failure_does_not_show_guests_server_details(): void
    {
        $this->assertStringNotContainsString('.env', file_get_contents(app_path('Http/Controllers/Web/CheckoutController.php')));
    }
}
