<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * How long pages take, as counts per day, route and time band. Counts instead
 * of one row per visit, so the table stays small however busy the site gets.
 */
final class PageSpeed
{
    /** Upper edge of each band in milliseconds; the last one holds everything slower. */
    private const BANDS = [50, 100, 200, 300, 500, 800, 1200, 2000, 3000, 5000, 10000, 60000];

    public static function record(string $route, int $ms): void
    {
        $band = 60000;
        foreach (self::BANDS as $edge) {
            if ($ms <= $edge) {
                $band = $edge;
                break;
            }
        }

        // Timing must never break a page, for example while the table is being created.
        rescue(fn () => DB::table('page_speeds')->upsert(
            [['day' => now()->toDateString(), 'route' => mb_substr($route, 0, 190), 'band_ms' => $band, 'hits' => 1]],
            ['day', 'route', 'band_ms'],
            ['hits' => DB::raw('hits + 1')],
        ), report: false);
    }

    /**
     * Slowest first. P95 is the time that 95 of every 100 visits stay within.
     *
     * @return list<array{route: string, hits: int, p95: int}>
     */
    public static function slowest(int $days = 7, int $limit = 10): array
    {
        return DB::table('page_speeds')
            ->where('day', '>', now()->subDays($days)->toDateString())
            ->groupBy('route', 'band_ms')->orderBy('band_ms')
            ->selectRaw('route, band_ms, SUM(hits) AS hits')
            ->get()
            ->groupBy('route')
            ->map(function ($bands, string $route) {
                $total = (int) $bands->sum('hits');
                $seen = 0;
                foreach ($bands as $band) {
                    $seen += (int) $band->hits;
                    if ($seen >= $total * 0.95) {
                        break;
                    }
                }

                return ['route' => $route, 'hits' => $total, 'p95' => (int) $band->band_ms];
            })
            ->sortBy([['p95', 'desc'], ['hits', 'desc']])
            ->take($limit)->values()->all();
    }

    public static function prune(int $days = 30): void
    {
        DB::table('page_speeds')->where('day', '<', now()->subDays($days)->toDateString())->delete();
    }
}
