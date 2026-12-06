<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The style-of-place chips on the home page, the host listing form, the admin
 * and the apps (via GET /api/v1/meta). This enum is the one place labels and
 * icons live, so they cannot drift apart.
 *
 * Chosen for North-East India. The old placeholder styles were renamed by
 * migration 2026_11_19_000001 (ryokan_heritage -> heritage_home,
 * beachfront -> riverside, urban_penthouse and modern_loft -> city_apartment).
 */
enum ListingCategory: string
{
    case Homestay = 'homestay';
    case HeritageHome = 'heritage_home';
    case TeaEstate = 'tea_estate';
    case HillView = 'hill_view';
    case Riverside = 'riverside';
    case PrivateVilla = 'private_villa';
    case CityApartment = 'city_apartment';
    case Cabin = 'cabin';
    case WorkationReady = 'workation_ready';

    /** Retired value => replacement, used by the migration and the bulk importer. */
    public const RENAMED = [
        'ryokan_heritage' => 'heritage_home',
        'beachfront' => 'riverside',
        'urban_penthouse' => 'city_apartment',
        'modern_loft' => 'city_apartment',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Homestay => 'Homestays',
            self::HeritageHome => 'Heritage homes',
            self::TeaEstate => 'Tea estates',
            self::HillView => 'Hill views',
            self::Riverside => 'Lakes & rivers',
            self::PrivateVilla => 'Villas',
            self::CityApartment => 'City apartments',
            self::Cabin => 'Cabins & cottages',
            self::WorkationReady => 'Work friendly',
        };
    }

    /** A 24x24 SVG path for the category strip. */
    public function icon(): string
    {
        return match ($this) {
            self::Homestay => 'M12 3 2 11h3v9h5v-6h4v6h5v-9h3L12 3Z',
            self::HeritageHome => 'M3 10 12 4l9 6v2H3v-2Zm2 4h14v6H5v-6Zm-2 8h18v-1H3v1Z',
            self::TeaEstate => 'M12 3c4 2 6 5.5 6 9a6 6 0 0 1-5 5.9V21h-2v-3.1A6 6 0 0 1 6 12c0-3.5 2-7 6-9Zm0 3.2C9.6 7.8 8 9.8 8 12a4 4 0 0 0 3 3.9V11h2v4.9A4 4 0 0 0 16 12c0-2.2-1.6-4.2-4-5.8Z',
            self::HillView => 'M2 20 9 8l4 6 2-3 7 9H2Zm14-14a2 2 0 1 1 0-4 2 2 0 0 1 0 4Z',
            self::Riverside => 'M2 15c2 0 2-1.5 4-1.5S8 15 10 15s2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5V16c-2 0-2 1.5-4 1.5S16 16 14 16s-2 1.5-4 1.5S8 16 6 16s-2 1.5-4 1.5V15Zm0 4c2 0 2-1.5 4-1.5S8 19 10 19s2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5V20c-2 0-2 1.5-4 1.5S16 20 14 20s-2 1.5-4 1.5S8 20 6 20s-2 1.5-4 1.5V19ZM12 3l6 8H6l6-8Z',
            self::PrivateVilla => 'M3 20v-8l9-6 9 6v8h-7v-5h-4v5H3Z',
            self::CityApartment => 'M5 21V8h6V3h8v18H5Zm3-3h3v-3H8v3Zm6 0h3v-3h-3v3Zm0-6h3V9h-3v3Z',
            self::Cabin => 'M12 3 3 10v11h18V10L12 3Zm0 6 5 4v6H7v-6l5-4Z',
            self::WorkationReady => 'M4 5h16v10H4V5Zm-2 12h20v2H2v-2Zm6-8h8v2H8V9Z',
        };
    }

    /** Accepts a current value or a retired one (old CSVs, old app builds, bookmarked links). */
    public static function fromLegacy(?string $value): ?self
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::tryFrom(self::RENAMED[$value] ?? $value);
    }

    /**
     * Reads a category the way people type it in a spreadsheet: any capitals,
     * spaces or hyphens, the name shown on the site ("Cabins & cottages"), or a
     * plain word ("Cottage", "Villa"). Null when nothing matches.
     */
    public static function fromImport(?string $value): ?self
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', str_replace('&', ' and ', strtolower((string) $value))), '_');
        if ($key === '') {
            return null;
        }

        $words = [
            'homestays' => self::Homestay, 'home_stay' => self::Homestay, 'home_stays' => self::Homestay,
            'heritage' => self::HeritageHome, 'heritage_homes' => self::HeritageHome,
            'tea_estates' => self::TeaEstate, 'tea_garden' => self::TeaEstate,
            'hill_views' => self::HillView, 'hills' => self::HillView, 'hill' => self::HillView,
            'lakes_and_rivers' => self::Riverside, 'lake' => self::Riverside, 'river' => self::Riverside,
            'lakeside' => self::Riverside, 'river_side' => self::Riverside,
            'villa' => self::PrivateVilla, 'villas' => self::PrivateVilla, 'private_villas' => self::PrivateVilla,
            'apartment' => self::CityApartment, 'apartments' => self::CityApartment, 'city_apartments' => self::CityApartment,
            'flat' => self::CityApartment,
            'cabins' => self::Cabin, 'cottage' => self::Cabin, 'cottages' => self::Cabin, 'cabins_and_cottages' => self::Cabin,
            'workation' => self::WorkationReady, 'work_friendly' => self::WorkationReady,
        ];

        return self::tryFrom(self::RENAMED[$key] ?? $key) ?? $words[$key] ?? null;
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
