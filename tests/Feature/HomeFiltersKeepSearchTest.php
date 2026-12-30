<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Using or clearing the filter panel must keep what the guest searched for. */
final class HomeFiltersKeepSearchTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const SEARCH = [
        'q' => 'pine', 'adults' => '2', 'children' => '1', 'infants' => '1', 'pets' => '1',
        'lat' => '25.57', 'lng' => '91.88', 'radius_km' => '100',
    ];

    public function test_the_filter_panel_carries_the_whole_search(): void
    {
        $this->makeListing($this->makeHost(), ['title' => 'Pine cottage']);

        $page = $this->get('/?'.http_build_query(self::SEARCH + ['city' => '', 'sort' => 'newest', 'price_min' => '100']))->assertOk();
        $panel = str($page->getContent())->after('<dialog id="filters"')->before('</dialog>')->toString();

        foreach (self::SEARCH + ['sort' => 'newest'] as $name => $value) {
            $this->assertStringContainsString('<input type="hidden" name="'.$name.'" value="'.$value.'">', $panel);
        }
        $this->assertStringNotContainsString('type="hidden" name="price_min"', $panel);
        $this->assertStringNotContainsString('name="city"', $panel);
    }

    public function test_clearing_the_filters_keeps_the_search(): void
    {
        $this->makeListing($this->makeHost(), ['title' => 'Pine cottage']);

        $page = $this->get('/?'.http_build_query(self::SEARCH + ['price_min' => '100', 'bedrooms' => '1']))->assertOk();
        $panel = str($page->getContent())->after('<dialog id="filters"')->before('</dialog>')->toString();
        preg_match('/<a href="[^"?]*\?([^"]*)"/', $panel, $link);
        parse_str(html_entity_decode($link[1] ?? ''), $kept);

        $this->assertEquals(self::SEARCH, $kept);
    }
}
