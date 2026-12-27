<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** What guests and hosts are told about payout timing matches the release setting. */
final class PayoutWordingTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_pages_say_check_out_by_default_and_follow_the_setting(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $stay = route('stays.show', $listing);

        $this->get('/')->assertOk()
            ->assertSee('release it 24 hours after you check out')
            ->assertSee('until 24 hours after check-out')
            ->assertSee('to raise a problem after check-in')
            ->assertSee('tell us within 24 hours of check-in')
            ->assertDontSee('after you check in')->assertDontSee('24 hours after check-in');
        $this->get($stay)->assertOk()
            ->assertSee('We keep the money until 24 hours after you check out')
            ->assertSee('Tell us about any problem within 24 hours of check-in')
            ->assertDontSee('after you check in');

        Settings::set('release_after', 'check_in');
        Settings::set('release_delay_hours', 48);

        $this->get('/')->assertOk()->assertSee('release it 48 hours after you check in');
        $this->get($stay)->assertOk()->assertSee('We keep the money until 48 hours after you check in');
    }

    public function test_hosts_are_told_check_out_everywhere(): void
    {
        $host = $this->makeHost();
        $this->actingAs($host);

        $this->get(route('host.dashboard'))->assertOk()->assertSee('until 24 hours after check-out, then moves to your bank');
        $this->get(route('host.requests'))->assertOk()->assertSee('You are paid 24 hours after check-out.');

        foreach (glob(app_path('Notifications/*.php')) as $file) {
            $this->assertStringNotContainsString('hours after they check in', (string) file_get_contents($file), $file);
        }
    }
}
