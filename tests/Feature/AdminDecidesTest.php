<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Pages\ContactSettings;
use App\Filament\Pages\FeeSettings;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\PlatformSetting;
use App\Services\Deposits\DepositService;
use App\Services\Reviews\ReviewService;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Business decisions are made in the admin panel, and the site, app and emails follow them. */
final class AdminDecidesTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const FEES = ['partner_reward_inr' => 750, 'host_reward_inr' => 350, 'problem_report_hours' => 36,
        'deposit_claim_hours' => 60, 'payout_change_hold_hours' => 96, 'review_window_days' => 21, 'signup_min_photos' => 4];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_fee_page_saves_rewards_and_rules_and_logs_who_changed_them(): void
    {
        $page = Livewire::test(FeeSettings::class)->assertSet('data.partner_reward_inr', 500)->assertSet('data.payout_change_hold_hours', 72);
        foreach (self::FEES as $key => $value) {
            $page->set("data.{$key}", $value);
        }
        $page->call('save')->assertHasNoErrors();

        foreach (self::FEES as $key => $value) {
            $this->assertSame($value, Settings::get($key), $key);
        }
        $log = AuditLog::query()->where('action', 'settings.changed')->where('entity_label', 'partner_reward_inr')->sole();
        $this->assertSame([auth()->id(), ['partner_reward_inr' => 500], ['partner_reward_inr' => 750]],
            [$log->actor_id, $log->old_value, $log->new_value]);
    }

    public function test_the_bank_change_pause_cannot_be_switched_off(): void
    {
        Livewire::test(FeeSettings::class)->set('data.payout_change_hold_hours', 0)->call('save')
            ->assertHasErrors('data.payout_change_hold_hours');
        $this->assertSame(72, Settings::get('payout_change_hold_hours'));
    }

    public function test_the_site_the_app_and_the_rules_follow_the_admin(): void
    {
        foreach (self::FEES + ['host_response_window_hours' => 30, 'commission_rate_bps' => 700, 'min_listing_photos' => 6] as $key => $value) {
            Settings::set($key, $value);
        }
        $booking = (new Booking)->forceFill(['check_out_date' => '2026-12-23']);
        $booking->setRelation('listing', null);   // no listing: check-out counts as 11:00
        $this->assertSame('2026-12-25 23:00', app(DepositService::class)->claimDeadline($booking)->format('Y-m-d H:i'));
        $this->assertSame(21, ReviewService::windowDays());

        auth()->logout();
        $this->get('/partner')->assertSee('₹750');
        $this->get('/host')->assertSee('7%')->assertDontSee('5%');
        $this->get('/help')->assertSee('within 36 hours of');
        $this->get('/')->assertSee('36h')->assertSee('Within 30 hours, or')->assertDontSee('24 hours of check-in');
        $this->getJson('/api/v1/app-config')->assertJson(['host_referral_reward_inr' => 350, 'partner_referral_reward_inr' => 750]);
    }

    public function test_the_contact_page_sets_the_grievance_officer_alerts_and_play_links(): void
    {
        Livewire::test(ContactSettings::class)
            ->set('data.grievance_name', 'Asha Rao')->set('data.grievance_email', 'asha@example.test')
            ->set('data.alert_email', 'ops@example.test')->set('data.guest_app_on_play', true)
            ->call('save')->assertHasNoErrors();

        $this->assertSame('ops@example.test', Settings::text('alert_email'));
        $this->get('/grievance-officer')->assertSee('Asha Rao')->assertSee('asha@example.test')
            ->assertSee('Get it on Google Play')->assertSee('Coming soon to Google Play');
    }

    public function test_saving_without_a_change_logs_nothing(): void
    {
        Livewire::test(ContactSettings::class)->call('save')->assertHasNoErrors();
        Livewire::test(FeeSettings::class)->call('save')->assertHasNoErrors();
        AuditLog::query()->delete();

        Livewire::test(ContactSettings::class)->call('save');
        Livewire::test(FeeSettings::class)->call('save');
        $this->assertSame([], AuditLog::query()->where('action', 'settings.changed')->pluck('entity_label')->all());
        $this->assertGreaterThan(20, PlatformSetting::query()->count());
    }
}
