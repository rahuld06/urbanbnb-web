<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Filament\AdminNavigation;
use App\Filament\Resources\BookingResource\Pages\ListBookings;
use App\Filament\Widgets\MarketplaceKpis;
use App\Models\Booking;
use App\Models\StayInspection;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The sidebar is grouped by business function and every entry opens. */
final class AdminMenuTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const GROUPS = [AdminNavigation::DASHBOARD, AdminNavigation::PEOPLE, AdminNavigation::PROPERTIES,
        AdminNavigation::BOOKINGS, AdminNavigation::FINANCE, AdminNavigation::SUPPORT, AdminNavigation::SETTINGS];

    private function signIn(AdminRole $role): void
    {
        $this->actingAs($this->makeUser(['admin_role' => $role], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array<string, array<string, string>> group => label => url */
    private function menu(): array
    {
        $menu = [];
        foreach (Filament::getNavigation() as $group) {
            foreach ($group->getItems() as $item) {
                $menu[(string) $group->getLabel()][$item->getLabel()] = $item->getUrl();
            }
        }

        return $menu;
    }

    public function test_super_admin_sees_seven_groups_in_order_and_every_link_opens(): void
    {
        $this->signIn(AdminRole::SuperAdmin);
        $this->get('/admin')->assertOk()->assertSee('Command Center');
        Livewire::test(MarketplaceKpis::class)->assertSeeInOrder(['Revenue', 'Active bookings', 'Active guests', 'Active hosts']);

        $menu = $this->menu();
        $this->assertSame(self::GROUPS, array_keys($menu));

        foreach ($menu as $group => $items) {
            foreach ($items as $label => $url) {
                // Menu items remember their highlight for one request; a real request starts with new ones.
                app()->forgetInstance(NavigationManager::class);
                $html = $this->get($url)->assertOk()->getContent();
                // Exactly the entry clicked is highlighted.
                preg_match_all('/<li[^>]*class="[^"]*fi-sidebar-item [^"]*fi-active[^"]*".*?fi-sidebar-item-label[^>]*>\s*(.*?)\s*<\/span>/s', $html, $m);
                $this->assertSame([$label], array_map(fn ($l) => html_entity_decode(trim($l), ENT_QUOTES), $m[1]), "$group > $label");
            }
        }
    }

    public function test_every_listable_screen_is_in_the_menu(): void
    {
        $this->signIn(AdminRole::SuperAdmin);
        $this->get('/admin')->assertOk();
        $urls = array_map(fn ($u) => strtok($u, '?'), array_merge(...array_map('array_values', array_values($this->menu()))));
        $panel = Filament::getPanel('admin');
        foreach ($panel->getResources() as $r) {
            $this->assertContains($r::getUrl(), $urls, $r);
        }
        foreach ($panel->getPages() as $p) {
            $this->assertContains($p::getUrl(), $urls, $p);
        }
    }

    public function test_support_staff_still_do_not_see_restricted_screens(): void
    {
        $this->signIn(AdminRole::Support);
        $this->get('/admin')->assertOk();
        $labels = array_merge(...array_map('array_keys', array_values($this->menu())));
        foreach (['Finance desk', 'Fees and timings', 'Contact and company', 'Pricing rules', 'Security deposits',
            'Payment gateway log', 'Flagged messages', 'Calendars', 'Bulk import listings', 'Website pages'] as $hidden) {
            $this->assertNotContains($hidden, $labels);
        }
        $this->assertContains('Verification Queue', $labels);
    }

    public function test_booking_tabs_sort_stays_by_stage(): void
    {
        $this->signIn(AdminRole::SuperAdmin);
        $listing = $this->makeListing($this->makeHost());
        $make = function (string $from, BookingStatus $status, array $more = []) use ($listing): Booking {
            $this->fakeRazorpay();
            $in = CarbonImmutable::parse($from);
            $b = app(\App\Services\BookingService::class)->createRequest($this->makeUser(), $listing, $in, $in->addDays(2), 1)['booking'];
            $b->forceFill(['status' => $status] + $more)->save();

            return $b;
        };
        $base = now()->addDays(10);
        $day = fn (int $n) => $base->copy()->addDays($n)->toDateString();
        $upcoming = $make($day(0), BookingStatus::Confirmed);
        $ongoing = $make($day(5), BookingStatus::CheckedIn);
        $left = $make($day(10), BookingStatus::CheckedIn, ['checked_out_at' => now()]);
        $cancelled = $make($day(15), BookingStatus::Cancelled);
        StayInspection::query()->create(['booking_id' => $ongoing->id, 'kind' => 'check_in', 'user_id' => $ongoing->customer_id,
            'checklist' => [], 'all_ok' => true]);

        $all = [$upcoming, $ongoing, $left, $cancelled];
        foreach (['upcoming' => [$upcoming], 'ongoing' => [$ongoing], 'completed' => [$left], 'cancelled' => [$cancelled],
            'door_checks' => [$ongoing], 'all' => $all] as $tab => $seen) {
            Livewire::test(ListBookings::class)->set('activeTab', $tab)
                ->assertCanSeeTableRecords($seen)
                ->assertCanNotSeeTableRecords(array_filter($all, fn ($b) => ! in_array($b, $seen, true)));
        }
    }
}
