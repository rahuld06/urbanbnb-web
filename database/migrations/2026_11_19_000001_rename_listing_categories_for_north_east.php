<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the placeholder listing styles (Ryokan heritage, Beachfront,
 * Penthouses, Lofts) with styles that fit North-East India.
 *
 * listings.category is an ENUM on MySQL (a CHECK constraint on SQLite), so this
 * runs in three steps: widen the column to accept old and new values, move the
 * rows, then narrow it to the new values only.
 *
 * The values are written out here, not read from App\Enums\ListingCategory, so
 * the migration keeps doing the same thing if the enum changes again later.
 */
return new class extends Migration
{
    private const OLD = [
        'ryokan_heritage', 'private_villa', 'urban_penthouse', 'modern_loft',
        'cabin', 'beachfront', 'workation_ready',
    ];

    private const NEW = [
        'homestay', 'heritage_home', 'tea_estate', 'hill_view', 'riverside',
        'private_villa', 'city_apartment', 'cabin', 'workation_ready',
    ];

    private const RENAMED = [
        'ryokan_heritage' => 'heritage_home',
        'beachfront' => 'riverside',
        'urban_penthouse' => 'city_apartment',
        'modern_loft' => 'city_apartment',
    ];

    public function up(): void
    {
        $this->setAllowed(array_values(array_unique([...self::OLD, ...self::NEW])));

        foreach (self::RENAMED as $from => $to) {
            DB::table('listings')->where('category', $from)->update(['category' => $to]);
        }

        $this->setAllowed(self::NEW);
    }

    /**
     * Best effort: city_apartment goes back to modern_loft, and the three new
     * North-East styles (homestay, tea_estate, hill_view) go back to cabin.
     */
    public function down(): void
    {
        $this->setAllowed(array_values(array_unique([...self::OLD, ...self::NEW])));

        $back = [
            'heritage_home' => 'ryokan_heritage',
            'riverside' => 'beachfront',
            'city_apartment' => 'modern_loft',
            'homestay' => 'cabin',
            'tea_estate' => 'cabin',
            'hill_view' => 'cabin',
        ];
        foreach ($back as $from => $to) {
            DB::table('listings')->where('category', $from)->update(['category' => $to]);
        }

        $this->setAllowed(self::OLD);
    }

    /** @param list<string> $values */
    private function setAllowed(array $values): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            // A plain MODIFY keeps the existing indexes and is quick on InnoDB.
            $list = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $values));
            DB::statement("ALTER TABLE listings MODIFY category ENUM({$list}) NOT NULL");

            return;
        }

        Schema::table('listings', function (Blueprint $table) use ($values) {
            $table->enum('category', $values)->change();
        });
    }
};
