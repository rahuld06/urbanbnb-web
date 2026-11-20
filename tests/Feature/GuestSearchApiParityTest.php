<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * The app's list and map use the public API with no sign-in. They must accept
 * the same filters as the website's search bar and filter panel.
 */
final class GuestSearchApiParityTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private function seedStays(): void
    {
        $host = $this->makeHost();
        $this->makeListing($host, [
            'title' => 'Pine cottage with wifi', 'bedrooms' => 2, 'beds' => 3, 'bathrooms' => 2,
            'max_guests' => 4, 'nightly_price_minor' => 300_000, 'amenities' => ['wifi', 'kitchen'],
            'instant_book' => true, 'rating_avg' => 4.8, 'rating_count' => 10,
            'latitude' => 25.57, 'longitude' => 91.88,
        ]);
        $this->makeListing($host, [
            'title' => 'Big family villa', 'bedrooms' => 4, 'beds' => 6, 'bathrooms' => 3,
            'max_guests' => 10, 'nightly_price_minor' => 900_000, 'amenities' => ['wifi'],
            'instant_book' => false, 'rating_avg' => 4.2, 'rating_count' => 3,
            'latitude' => 25.58, 'longitude' => 91.89,
        ]);
        $this->makeListing($host, [
            'title' => 'Guwahati river flat', 'city' => 'Guwahati', 'bedrooms' => 1, 'beds' => 1,
            'max_guests' => 2, 'nightly_price_minor' => 200_000, 'amenities' => [],
            'latitude' => 26.14, 'longitude' => 91.74,
        ]);
    }

    /** @return list<string> */
    private function listTitles(string $query): array
    {
        $this->assertGuest();

        return collect($this->getJson('/api/v1/listings?'.$query)->assertOk()->json('data'))->pluck('title')->sort()->values()->all();
    }

    /** @return list<string> */
    private function mapTitles(string $query): array
    {
        return collect($this->getJson('/api/v1/listings/map?bounds=25.0,91.0,26.5,92.5&'.$query)->assertOk()->json('pins'))
            ->pluck('title')->sort()->values()->all();
    }

    public function test_a_signed_out_guest_can_use_every_website_filter_on_the_list(): void
    {
        $this->seedStays();

        $this->assertSame(['Big family villa', 'Pine cottage with wifi'], $this->listTitles('price_min=2500&price_max=10000'));
        $this->assertSame(['Big family villa'], $this->listTitles('bedrooms=3'));
        $this->assertSame(['Big family villa'], $this->listTitles('beds=5&bathrooms=3'));
        $this->assertSame(['Pine cottage with wifi'], $this->listTitles('amenities[]=wifi&amenities[]=kitchen'));
        $this->assertSame(['Pine cottage with wifi'], $this->listTitles('amenities=wifi,kitchen'));
        $this->assertSame(['Pine cottage with wifi'], $this->listTitles('instant_book=1'));
        $this->assertSame(['Pine cottage with wifi'], $this->listTitles('rating_min=4.5'));
        // Adults and children add up, as on the website.
        $this->assertSame(['Big family villa'], $this->listTitles('adults=4&children=2'));
        $this->assertSame(['Big family villa', 'Pine cottage with wifi'], $this->listTitles('guests=3'));
        $this->assertSame(['Pine cottage with wifi'], $this->listTitles('q=pine'));
    }

    public function test_the_map_applies_the_same_filters_without_a_sign_in(): void
    {
        $this->seedStays();
        $this->assertGuest();

        $this->assertSame(['Big family villa', 'Guwahati river flat', 'Pine cottage with wifi'], $this->mapTitles(''));
        $this->assertSame(['Pine cottage with wifi'], $this->mapTitles('amenities[]=kitchen'));
        $this->assertSame(['Big family villa'], $this->mapTitles('bedrooms=3&price_max=10000'));
        $this->assertSame(['Guwahati river flat'], $this->mapTitles('city=Guwahati'));
        $this->assertSame([], $this->mapTitles('rating_min=5'));
    }

    public function test_bad_filters_are_rejected_not_ignored(): void
    {
        $this->getJson('/api/v1/listings?amenities[]=jacuzzi-on-the-moon')->assertStatus(422);
        $this->getJson('/api/v1/listings/map?bounds=nonsense')->assertStatus(422);
    }
}
