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
        return array_key_exists($key, CancellationTiers::all());
    }

    /**
     * Share of the stay refunded, in basis points, for a cancellation made now.
     *
     * @param  list<array{0: int, 1: int}>  $steps
     */
    public static function refundBps(array $steps, CarbonInterface $arrival, CarbonInterface $now): int
    {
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
     * @param  list<array{0: int, 1: int}>  $steps
     * @return array{stay_refund_minor: int, deposit_refund_minor: int, bps: int}
     */
    public static function refund(
        array $steps,
        CarbonInterface $arrival,
        CarbonInterface $now,
        int $stayMinor,
        int $depositMinor,
    ): array {
        $bps = self::refundBps($steps, $arrival, $now);

        return [
            'stay_refund_minor' => intdiv($stayMinor * $bps + 5_000, 10_000),
            'deposit_refund_minor' => $depositMinor,
            'bps' => $bps,
        ];
    }
}
