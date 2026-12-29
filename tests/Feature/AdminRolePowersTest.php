<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Resources\HostProfileResource\Pages\ListHostProfiles;
use App\Filament\Resources\HostProfileResource\Pages\ReviewHostProfile;
use App\Filament\Resources\ListingModerationResource\Pages\ListPendingListings;
use App\Filament\Resources\ListingModerationResource\Pages\ReviewListing;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Each admin level only gets the approval buttons its role allows (App\Enums\AdminRole). */
final class AdminRolePowersTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    /** @return array<string, array{AdminRole, bool, bool}> role, may moderate, may move money and suspend */
    public static function roles(): array
    {
        return [
            'support' => [AdminRole::Support, false, false],
            'auditor' => [AdminRole::Auditor, true, false],
            'super admin' => [AdminRole::SuperAdmin, true, true],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_the_right_levels_can_decide(AdminRole $role, bool $moderates, bool $isSuper): void
    {
        $this->actingAs($this->makeUser(['admin_role' => $role], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $can = $moderates ? 'Visible' : 'Hidden';
        $super = $isSuper ? 'Visible' : 'Hidden';

        $listing = $this->makeListing($this->makeHost(), ['status' => 'pending_approval']);
        $page = Livewire::test(ReviewListing::class, ['record' => $listing->getRouteKey()]);
        $list = Livewire::test(ListPendingListings::class);
        foreach (['approve', 'reject'] as $action) {
            $list->{"assertTableAction{$can}"}($action, $listing);
            $page->{"assertAction{$can}"}($action);
        }

        $waiting = $this->makeHost()->hostProfile;
        $waiting->forceFill(['status' => 'pending_review', 'bank_registered_name' => 'A NAME', 'bank_validated_at' => null])->save();
        $approved = $this->makeHost()->hostProfile;
        $page = Livewire::test(ReviewHostProfile::class, ['record' => $waiting->getRouteKey()]);
        $hosts = Livewire::test(ListHostProfiles::class);
        foreach (['approve', 'reject'] as $action) {
            $hosts->{"assertTableAction{$can}"}($action, $waiting);
            $page->{"assertAction{$can}"}($action);
        }
        $hosts->{"assertTableAction{$super}"}('verifyBank', $waiting)->{"assertTableAction{$super}"}('suspend', $approved);
    }

    public function test_a_support_agent_cannot_force_an_approval(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $listing = $this->makeListing($this->makeHost(), ['status' => 'pending_approval']);

        // What a tampered browser request would send.
        Livewire::test(ListPendingListings::class)->call('mountTableAction', 'approve', (string) $listing->getKey())->call('callMountedTableAction');
        Livewire::test(ReviewListing::class, ['record' => $listing->getRouteKey()])->call('mountAction', 'approve')->call('callMountedAction');

        $this->assertSame('pending_approval', $listing->refresh()->status->value);
    }
}
