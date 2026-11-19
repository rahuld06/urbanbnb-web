<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use Carbon\CarbonImmutable;

/**
 * A small iCalendar reader, deliberately not a full implementation.
 *
 * Booking calendars use a narrow slice of RFC 5545: VEVENT blocks with DTSTART,
 * DTEND and UID. Pulling in a general-purpose library for that would add a
 * dependency and a parser far larger than the problem.
 *
 * Handles the two things that actually bite: folded lines (continuations begin
 * with a space or tab) and both date-only and timestamp forms.
 */
final class IcalParser
{
    /**
     * @return list<array{uid: string, start: CarbonImmutable, end: CarbonImmutable, summary: ?string}>
     */
    public function parse(string $raw): array
    {
        $events = [];
        $current = null;

        foreach ($this->unfold($raw) as $line) {
            $upper = strtoupper($line);

            if ($upper === 'BEGIN:VEVENT') {
                $current = [];

                continue;
            }

            if ($upper === 'END:VEVENT') {
                if ($current !== null && isset($current['start'], $current['end'])) {
                    $events[] = [
                        'uid' => $current['uid'] ?? md5($current['start']->toDateString().$current['end']->toDateString()),
                        'start' => $current['start'],
                        'end' => $current['end'],
                        'summary' => $current['summary'] ?? null,
                    ];
                }
                $current = null;

                continue;
            }

            if ($current === null || ! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $property = strtoupper(explode(';', $name)[0]);

            match ($property) {
                'UID' => $current['uid'] = mb_substr(trim($value), 0, 180),
                'DTSTART' => $current['start'] = $this->date($value),
                'DTEND' => $current['end'] = $this->date($value),
                'SUMMARY' => $current['summary'] = mb_substr(trim($value), 0, 120),
                default => null,
            };

            // A malformed date leaves a null behind; drop the event rather than guess.
            if (isset($current['start']) && $current['start'] === null) {
                $current = null;
            }
        }

        return $events;
    }

    /** @return list<string> */
    private function unfold(string $raw): array
    {
        $lines = preg_split('/\r\n|\n|\r/', $raw) ?: [];
        $out = [];

        foreach ($lines as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $out !== []) {
                $out[count($out) - 1] .= substr($line, 1);

                continue;
            }

            $out[] = $line;
        }

        return $out;
    }

    private function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);

        try {
            // 20260415 (date only), 20260415T140000Z, or 20260415T140000
            if (preg_match('/^(\d{8})(T\d{6}Z?)?$/', $value, $m)) {
                return CarbonImmutable::createFromFormat('Ymd', $m[1])->startOfDay();
            }

            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
