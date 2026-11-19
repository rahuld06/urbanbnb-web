<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ListingCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The North-East category set replaces the old placeholder styles everywhere. */
final class ListingCategoryCleanupTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const RETIRED = ['ryokan_heritage', 'beachfront', 'urban_penthouse', 'modern_loft'];

    public function test_every_category_has_a_label_and_an_icon_and_none_are_retired(): void
    {
        foreach (ListingCategory::cases() as $c) {
            $this->assertNotSame('', $c->label());
            $this->assertMatchesRegularExpression('/^M[0-9 .,A-Za-z-]+$/', $c->icon());
            $this->assertNotContains($c->value, self::RETIRED);
        }
        $this->assertSame(ListingCategory::HeritageHome, ListingCategory::fromLegacy('ryokan_heritage'));
        $this->assertSame(ListingCategory::Riverside, ListingCategory::fromLegacy('beachfront'));
        $this->assertSame(ListingCategory::CityApartment, ListingCategory::fromLegacy('urban_penthouse'));
        $this->assertSame(ListingCategory::Homestay, ListingCategory::fromLegacy('homestay'));
        $this->assertNull(ListingCategory::fromLegacy('nonsense'));
    }

    public function test_the_home_page_strip_and_api_meta_show_only_the_new_names(): void
    {
        $this->makeListing($this->makeHost());

        $html = $this->get('/')->assertOk()->getContent();
        foreach (['Ryokan', 'Beachfront', 'Penthouses', 'Lofts'] as $old) {
            $this->assertStringNotContainsString($old, $html);
        }
        $this->assertStringContainsString('Homestays', $html);
        $this->assertStringContainsString('Tea estates', $html);

        $meta = $this->getJson('/api/v1/meta')->assertOk()->json('categories');
        $this->assertSame(array_column(ListingCategory::cases(), 'value'), array_column($meta, 'value'));
        $this->assertContains('Hill views', array_column($meta, 'label'));
    }

    public function test_an_old_category_link_still_filters_to_the_renamed_style(): void
    {
        $host = $this->makeHost();
        $this->makeListing($host, ['title' => 'Ahom era courtyard house', 'category' => 'heritage_home']);
        $this->makeListing($host, ['title' => 'Police Bazar flat with lift', 'category' => 'city_apartment']);

        $this->get('/?category=ryokan_heritage')->assertOk()
            ->assertSee('Ahom era courtyard house')->assertDontSee('Police Bazar flat with lift')
            ->assertSee('Heritage homes');

        $titles = array_column($this->getJson('/api/v1/listings?category=urban_penthouse')->assertOk()->json('data'), 'title');
        $this->assertSame(['Police Bazar flat with lift'], $titles);
    }

    public function test_the_migration_moves_existing_rows_and_rejects_old_values(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $migration = require database_path('migrations/2026_11_19_000001_rename_listing_categories_for_north_east.php');

        // Put the table back the way production has it today, with an old value in it.
        $migration->down();
        DB::table('listings')->where('id', $listing->id)->update(['category' => 'beachfront']);

        $migration->up();
        $this->assertSame('riverside', DB::table('listings')->where('id', $listing->id)->value('category'));

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('listings')->where('id', $listing->id)->update(['category' => 'beachfront']);
    }
}
