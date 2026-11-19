<?php

declare(strict_types=1);

namespace App\Services\Cancellation;

use Carbon\CarbonInterface;

/**
 * Pure arithmetic for cancellation tiers. No database, no side effects, so the
 * rules can be tested without a booking and read in one place.
 */
final class CancellationPolicy
{
    public static function exists(string $key): bool
    {
        return array_key_exists($key, (array) config('cancellation.policies'));
    }

    /** Share of the stay refunded, in basis points, for a cancellation made now. */
    public static function refundBps(string $policy, CarbonInterface $arrival, CarbonInterface $now): int
    {
        $steps = config("cancellation.policies.{$policy}.steps")
            ?? config('cancellation.policies.'.config('cancellation.default').'.steps');

        // Negative once arrival has passed; the last step always matches.
        $hoursLeft = (int) floor(($arrival->getTimestamp() - $now->getTimestamp()) / 3600);

        foreach ($steps as [$hours, $bps]) {
            if ($hoursLeft >= $hours) {
                return $bps;
            }
        }

        return (int) end($steps)[1];
    }

    /**
     * Money back for a cancellation, split so the caller can refund each part
     * the right way.
     *
     * @return array{stay_refund_minor: int, deposit_refund_minor: int, bps: int}
     */
    public static function refund(
        string $policy,
        CarbonInterface $arrival,
        CarbonInterface $now,
        int $stayMinor,
        int $depositMinor,
    ): array {
        $bps = self::refundBps($policy, $arrival, $now);

        return [
            'stay_refund_minor' => intdiv($stayMinor * $bps + 5_000, 10_000),
            'deposit_refund_minor' => $depositMinor,
            'bps' => $bps,
        ];
    }
}
