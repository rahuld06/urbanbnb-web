<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Resources\ListingModerationResource\Pages\EditListing;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** An admin can open and save a listing from Listing moderation. */
final class AdminListingEditTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_an_admin_saves_a_listing_edit(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $listing = $this->makeListing($this->makeHost());
        $listing->photos()->create(['path' => 'listings/x/1.jpg', 'position' => 1]);

        Livewire::test(EditListing::class, ['record' => $listing->getRouteKey()])
            ->assertOk()
            ->set('data.title', 'Cloud Crest Retreat (edited)')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Cloud Crest Retreat (edited)', $listing->refresh()->title);
    }
}
