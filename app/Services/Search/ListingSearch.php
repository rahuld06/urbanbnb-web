<?php

declare(strict_types=1);

namespace App\Services\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Text, radius and map-area search, shared by the website and the API so the two
 * can never disagree about what "near Shillong" means.
 *
 * Radius search is two steps. A bounding box on the (indexed) latitude and
 * longitude columns throws away almost everything cheaply; the exact great-circle
 * distance is then worked out only for what is left.
 *
 * Both use the same ~1 km rounding guests see, never the exact position:
 * otherwise shrinking the map around a stay would find its front door.
 */
final class ListingSearch
{
    private const EARTH_RADIUS_KM = 6371.0;

    /** Words in the search box, each of which must be found somewhere. */
    public function text(Builder $query, ?string $text): Builder
    {
        $words = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach (array_slice($words, 0, 6) as $word) {
            // Escape LIKE wildcards so a "%" typed into the box is just a "%".
            $like = '%'.addcslashes(mb_substr($word, 0, 40), '\\%_').'%';

            $query->where(fn (Builder $q) => $q
                ->where('title', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('locality', 'like', $like)
                ->orWhere('state', 'like', $like)
                ->orWhere('description', 'like', $like));
        }

        return $query;
    }

    /** Everything within $radiusKm of a point. Adds a distance_km column and filters on it. */
    public function near(Builder $query, float $lat, float $lng, float $radiusKm): Builder
    {
        $radiusKm = max(1.0, min($radiusKm, 500.0));

        // One degree of latitude is ~111 km; longitude shrinks with latitude. The extra 0.01 covers the rounding.
        $dLat = $radiusKm / 111.0 + 0.01;
        $dLng = $radiusKm / (111.0 * max(0.01, cos(deg2rad($lat)))) + 0.01;

        $this->ensureMathFunctions();
        $distance = $this->distanceSql();

        return $query
            ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
            ->selectRaw("listings.*, {$distance} AS distance_km", [$lat, $lng, $lat])
            ->whereRaw("{$distance} <= ?", [$lat, $lng, $lat, $radiusKm]);
    }

    /** Inside a map viewport: [south, west, north, east]. */
    public function within(Builder $query, float $south, float $west, float $north, float $east): Builder
    {
        [$south, $north, $west, $east] = [min($south, $north), max($south, $north), min($west, $east), max($west, $east)];

        // The first two lines let the database use its index; the next two decide.
        return $query
            ->whereBetween('latitude', [$south - 0.01, $north + 0.01])
            ->whereBetween('longitude', [$west - 0.01, $east + 0.01])
            ->whereRaw('ROUND(latitude, 2) BETWEEN (? + 0) AND (? + 0)', [$south, $north])
            ->whereRaw('ROUND(longitude, 2) BETWEEN (? + 0) AND (? + 0)', [$west, $east]);
    }

    /** "south,west,north,east" as sent by a map. @return array{float,float,float,float}|null */
    public static function parseBounds(?string $raw): ?array
    {
        $parts = array_map('trim', explode(',', (string) $raw));

        if (count($parts) !== 4 || count(array_filter($parts, 'is_numeric')) !== 4) {
            return null;
        }

        [$s, $w, $n, $e] = array_map('floatval', $parts);

        if ($s < -90 || $n > 90 || $w < -180 || $e > 180 || $s >= $n || $w >= $e) {
            return null;
        }

        // A viewport wider than a few countries is a request to dump the table.
        return ($n - $s) > 30 || ($e - $w) > 40 ? null : [$s, $w, $n, $e];
    }

    /** Great-circle (haversine) distance in km from two bound parameters (lat, lng) and a third lat. */
    private function distanceSql(): string
    {
        $r = self::EARTH_RADIUS_KM;

        // The bound values are, in order: the point's latitude, its longitude, its latitude again.
        // Clamped so rounding can never push acos() outside [-1, 1].
        return "({$r} * ACOS(LEAST(1.0, GREATEST(-1.0, "
            .'COS(RADIANS(?)) * COS(RADIANS(ROUND(listings.latitude, 2))) * COS(RADIANS(ROUND(listings.longitude, 2)) - RADIANS(?))'
            .' + SIN(RADIANS(?)) * SIN(RADIANS(ROUND(listings.latitude, 2)))))))';
    }

    /**
     * SQLite (used by local development and tests) has no trigonometry unless it
     * was compiled with it. MySQL always does. Register the few we need.
     */
    private function ensureMathFunctions(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = DB::connection()->getPdo();
        foreach (['cos' => 'cos', 'sin' => 'sin', 'acos' => 'acos', 'radians' => 'deg2rad'] as $name => $fn) {
            $pdo->sqliteCreateFunction($name, $fn, 1);
        }
        $pdo->sqliteCreateFunction('least', fn ($a, $b) => min($a, $b), 2);
        $pdo->sqliteCreateFunction('greatest', fn ($a, $b) => max($a, $b), 2);
    }
}
