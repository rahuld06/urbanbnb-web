<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\PricingRule;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Works out the nightly rate for a stay from the host's base price and whatever
 * rules apply.
 *
 * Three things keep this safe:
 *
 *   1. It only ever moves the NIGHTLY rate. Fees, commission and the escrow
 *      split are calculated afterwards from the adjusted base, so the invariant
 *      gross = guest fee + commission + host payout still holds, enforced by
 *      the database CHECK constraint.
 *
 *   2. Every result is clamped to the global floor and ceiling, and never falls
 *      below the host's own price by more than the configured limit. A rule
 *      with a typo cannot sell a room for ₹1.
 *
 *   3. It runs at quote time only. The booking stores its own rate, so changing
 *      a rule tomorrow cannot alter a stay somebody already paid for.
 *
 * Percentages are basis points and every step rounds half-up as an integer. No
 * float ever touches money.
 */
final class PricingEngine
{
    /** Call after a rule is created, changed or deleted so the next quote sees it. */
    public static function forget(Listing|int $listing): void
    {
        Cache::forget('pricing.rules.'.($listing instanceof Listing ? $listing->id : $listing));
    }

    /** @return array{nightly_minor: int, applied: list<array{label: string, change: string}>} */
    public function nightlyFor(Listing $listing, CarbonImmutable $checkIn, CarbonImmutable $checkOut, ?int $baseOverride = null): array
    {
        $base = $baseOverride ?? $listing->nightly_price_minor;

        if (! Settings::get('pricing_engine_enabled')) {
            return ['nightly_minor' => $base, 'applied' => []];
        }

        $nights = max(1, (int) $checkIn->diffInDays($checkOut));
        $leadDays = (int) CarbonImmutable::today()->diffInDays($checkIn, false);

        $rules = $this->rulesFor($listing);
        $applied = [];
        $rate = $base;

        foreach ($rules as $rule) {
            if (! $this->matches($rule, $listing, $checkIn, $checkOut, $nights, $leadDays)) {
                continue;
            }

            $before = $rate;

            $rate = $rule->adjustment_type === 'percent'
                ? $rate + $this->bps($rate, $rule->adjustment_bps)
                : $rate + $rule->adjustment_minor;

            if ($rate !== $before) {
                $applied[] = [
                    'label' => $rule->name,
                    'change' => ($rate > $before ? '+' : '−').'₹'.number_format(abs($rate - $before) / 100),
                ];
            }
        }

        return ['nightly_minor' => $this->clamp($rate, $base), 'applied' => $applied];
    }

    /**
     * Rules are cached per listing for a minute. Pricing is read on every quote
     * and every search card; the rule set changes a few times a month.
     *
     * @return \Illuminate\Support\Collection<int, PricingRule>
     */
    private function rulesFor(Listing $listing): \Illuminate\Support\Collection
    {
        return Cache::remember(
            "pricing.rules.{$listing->id}",
            now()->addMinute(),
            fn () => PricingRule::query()
                ->where('is_active', true)
                ->orderBy('priority')
                ->get()
                ->filter(fn (PricingRule $rule) => $rule->appliesTo($listing))
                ->values(),
        );
    }

    private function matches(
        PricingRule $rule,
        Listing $listing,
        CarbonImmutable $checkIn,
        CarbonImmutable $checkOut,
        int $nights,
        int $leadDays,
    ): bool {
        // Season rules compare their dates with the nights being stayed. Every
        // other kind compares them with today (a promotion window).
        if ($rule->rule_type === 'season') {
            return ($rule->effective_from === null || $rule->effective_from->lt($checkOut))
                && ($rule->effective_until === null || $rule->effective_until->gte($checkIn));
        }

        $today = CarbonImmutable::today();
        if (($rule->effective_from !== null && $rule->effective_from->gt($today))
            || ($rule->effective_until !== null && $rule->effective_until->lt($today))) {
            return false;
        }

        return match ($rule->rule_type) {
            // Applies when any night of the stay falls on a Friday or Saturday.
            'weekend' => $this->touchesWeekend($checkIn, $checkOut),

            'occupancy' => $this->cityOccupancy($listing->city)
                >= (int) ($rule->conditions['threshold'] ?? 80),

            'last_minute' => $leadDays >= 0 && $leadDays <= (int) ($rule->conditions['days'] ?? 3),

            'early_bird' => $leadDays >= (int) ($rule->conditions['days'] ?? 60),

            'length_of_stay' => $nights >= (int) ($rule->conditions['nights'] ?? 7),

            default => false,
        };
    }

    private function touchesWeekend(CarbonImmutable $checkIn, CarbonImmutable $checkOut): bool
    {
        for ($day = $checkIn; $day->lt($checkOut); $day = $day->addDay()) {
            if (in_array($day->dayOfWeek, [CarbonImmutable::FRIDAY, CarbonImmutable::SATURDAY], true)) {
                return true;
            }
        }

        return false;
    }

    /** Share of the next 30 nights already taken across a city, as a percentage. */
    private function cityOccupancy(string $city): int
    {
        return Cache::remember("pricing.occupancy.{$city}", now()->addMinutes(15), function () use ($city) {
            $listings = Listing::query()->approved()->where('city', $city)->pluck('id');

            if ($listings->isEmpty()) {
                return 0;
            }

            $sold = ListingNight::query()
                ->whereIn('listing_id', $listings)
                ->where('source', 'booking')
                ->whereBetween('night', [now(), now()->addDays(30)])
                ->count();

            return (int) round($sold / ($listings->count() * 30) * 100);
        });
    }

    /**
     * The guard rail. Whatever the rules said, the result stays inside the
     * global bounds and within a sane distance of the host's own price.
     */
    private function clamp(int $rate, int $base): int
    {
        $floorPct = max(10, Settings::get('pricing_min_percent_of_base'));   // never below x% of the host's price
        $ceilPct = max(100, Settings::get('pricing_max_percent_of_base'));   // never above y%

        $rate = max($rate, intdiv($base * $floorPct, 100));
        $rate = min($rate, intdiv($base * $ceilPct, 100));

        $globalFloor = Settings::get('pricing_global_min_minor');
        $globalCeiling = Settings::get('pricing_global_max_minor');

        if ($globalFloor > 0) {
            $rate = max($rate, $globalFloor);
        }

        if ($globalCeiling > 0) {
            $rate = min($rate, $globalCeiling);
        }

        return max(10000, $rate);   // ₹100 absolute floor, whatever anyone configures
    }

    private function bps(int $amountMinor, int $bps): int
    {
        $sign = $bps < 0 ? -1 : 1;

        return $sign * intdiv(abs($amountMinor * $bps) + 5_000, 10_000);
    }
}
