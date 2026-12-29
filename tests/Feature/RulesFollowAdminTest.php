<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Pages\FeeSettings;
use App\Filament\Resources\PageResource;
use App\Models\Booking;
use App\Models\Page;
use App\Services\BookingService;
use App\Services\Cancellation\CancellationTiers;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\PageSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Cancellation policies and the written pages follow the admin settings; bookings keep the terms they were made under. */
final class RulesFollowAdminTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const PAGES = ['about-us', 'cancellation-options', 'hosting-responsibly', 'how-and-when-you-get-paid', 'how-urbanbnb-protection-works', 'terms'];

    private function admin(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function book(string $policy): Booking
    {
        $this->fakeRazorpay();
        $listing = $this->makeListing($this->makeHost(), ['cancellation_policy' => $policy]);
        $in = CarbonImmutable::now()->addDays(30);

        return app(BookingService::class)->createRequest($this->makeUser(), $listing, $in, $in->addDays(2), 2)['booking']->refresh();
    }

    public function test_an_admin_changes_a_policy_and_only_new_bookings_follow(): void
    {
        $old = $this->book('moderate');
        $this->admin();
        Livewire::test(FeeSettings::class)->assertSet('data.cancel_moderate_full_hours', 120)
            ->set('data.cancel_moderate_full_hours', 240)->set('data.cancel_moderate_part_hours', 72)
            ->set('data.cancel_moderate_part_percent', 30)->call('save')->assertHasNoErrors();
        $new = $this->book('moderate');

        $this->assertSame([[120, 10_000], [48, 5_000], [0, 0]], $old->cancellationTerms()['steps']);
        $this->assertSame([[240, 10_000], [72, 3_000], [0, 0]], $new->cancellationTerms()['steps']);
        $this->assertSame('Full refund up to 10 days before check-in, 30% up to 3 days before, then nothing.', $new->cancellationTerms()['summary']);

        // Eight days before arrival the first guest still gets everything; the second gets the new share.
        $this->travelTo($old->scheduled_arrival_at->subDays(8));
        $this->assertSame(10_000, app(BookingService::class)->cancellationPreview($old)['bps']);
        $this->assertSame(3_000, app(BookingService::class)->cancellationPreview($new)['bps']);

        // The app shows the same amount before the guest cancels.
        $new->forceFill(['status' => 'confirmed'])->save();
        $back = number_format(app(BookingService::class)->cancellationPreview($new)['refund_minor'] / 100, 2);
        Sanctum::actingAs($new->customer, ['*']);
        $this->assertSame("You would get ₹{$back} back under this place's cancellation policy.", $this
            ->getJson("/api/v1/customer/bookings/{$new->reference}")->assertOk()->json('data.cancel_note'));

        $this->get(route('stays.show', $new->listing))->assertSee('30% up to 3 days before')->assertDontSee('you get all of it back');
    }

    public function test_the_part_refund_must_be_closer_to_check_in_and_smaller_than_full(): void
    {
        $this->admin();
        Livewire::test(FeeSettings::class)->set('data.cancel_strict_part_hours', 400)->set('data.cancel_flexible_part_percent', 100)
            ->call('save')->assertHasErrors(['data.cancel_strict_part_hours', 'data.cancel_flexible_part_percent']);
        $this->assertSame(config('cancellation.policies'), CancellationTiers::all());
    }

    public function test_checkout_shows_the_terms_of_that_booking(): void
    {
        $booking = $this->book('strict');
        $this->actingAs($booking->customer)->get(route('checkout.show', $booking))->assertOk()
            ->assertSee($booking->cancellationTerms()['summary'])->assertDontSee('Free cancellation before check-in');
    }

    public function test_the_written_pages_and_the_app_follow_the_settings(): void
    {
        $this->seed(PageSeeder::class);
        foreach (['host_response_window_hours' => 30, 'problem_report_hours' => 36, 'payout_change_hold_hours' => 96, 'cancel_strict_part_percent' => 20] as $key => $value) {
            Settings::set($key, $value);
        }

        foreach (self::PAGES as $slug) {
            $html = $this->get("/{$slug}")->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\[[a-z]+_[a-z]+(_[a-z]+)?\]/', $html, "$slug shows a code");
        }
        $this->get('/cancellation-options')->assertSee('expires after 30 hours')->assertSee('within 36 hours of check-in')->assertSee('20% up to');
        $this->get('/how-and-when-you-get-paid')->assertSee('Payouts pause for 96 hours')->assertSee('released 24 hours after check-out');
        $this->assertStringContainsString('30 hours', $this->getJson('/api/v1/pages/hosting-responsibly')->assertOk()->json('body_html'));
        $this->getJson('/api/v1/app-config')->assertJson(['payout_timing' => '24 hours after check-out', 'problem_report_hours' => 36, 'host_response_hours' => 30]);
    }

    public function test_the_migration_only_changes_our_own_old_sentences(): void
    {
        $this->seed(PageSeeder::class);
        $migration = require database_path('migrations/2026_12_30_000002_pages_follow_the_admin_settings.php');
        $new = Page::query()->whereIn('slug', self::PAGES)->pluck('body', 'slug')->all();

        $migration->down();
        $this->assertStringContainsString('A request expires after 24 hours.', Page::query()->where('slug', 'cancellation-options')->value('body'));
        Page::query()->where('slug', 'about-us')->update(['body' => '<p>Written by an admin.</p>']);
        $migration->up();

        $this->assertSame(['about-us' => '<p>Written by an admin.</p>'] + $new, Page::query()->whereIn('slug', self::PAGES)->pluck('body', 'slug')->all() + $new);
    }

    public function test_the_page_editor_lists_the_codes(): void
    {
        $this->seed(PageSeeder::class);
        $this->admin();
        $this->get(PageResource::getUrl('edit', ['record' => Page::query()->where('slug', 'terms')->sole()]))->assertOk()->assertSee('[problem_hours]');
    }
}
