<?php

declare(strict_types=1);

namespace App\Services\Cancellation;

use App\Support\Settings;

/**
 * The cancellation policies a host can pick, with the hours and percentage set
 * by an admin (Fees and timings). A booking keeps a copy of the terms it was
 * made under, so a change here only affects new bookings.
 */
final class CancellationTiers
{
    /** Tiers an admin can change. 'platform' (full refund until arrival) is fixed. */
    public const EDITABLE = ['flexible', 'moderate', 'strict'];

    /** @return array<string, array{label: string, summary: string, steps: list<array{0: int, 1: int}>}> */
    public static function all(): array
    {
        $tiers = (array) config('cancellation.policies');

        foreach (self::EDITABLE as $key) {
            $full = Settings::get("cancel_{$key}_full_hours");
            $part = Settings::get("cancel_{$key}_part_hours");
            $percent = Settings::get("cancel_{$key}_part_percent");

            $tiers[$key]['steps'] = [[$full, 10_000], [$part, $percent * 100], ...($part > 0 ? [[0, 0]] : [])];
            $tiers[$key]['summary'] = self::summary($full, $part, $percent);
        }

        return $tiers;
    }

    /** @return array{label: string, summary: string, steps: list<array{0: int, 1: int}>} */
    public static function find(?string $key): array
    {
        $tiers = self::all();

        return $tiers[$key] ?? $tiers[(string) config('cancellation.default')];
    }

    private static function summary(int $full, int $part, int $percent): string
    {
        $share = $percent === 50 ? 'half' : "{$percent}%";

        return 'Full refund up to '.self::time($full).' before check-in'.($part > 0
            ? ", {$share} up to ".self::time($part).' before, then nothing.'
            : ". After that, {$share} of the stay is refunded.");
    }

    private static function time(int $hours): string
    {
        return $hours >= 48 && $hours % 24 === 0 ? ($hours / 24).' days' : "{$hours} hours";
    }
}
