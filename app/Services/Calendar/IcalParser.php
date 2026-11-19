<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * A small iCalendar reader, deliberately not a full implementation.
 *
 * Booking calendars use a narrow slice of RFC 5545. This reads that slice and
 * the parts of it that real feeds from Airbnb, Booking.com, Google Calendar and
 * Outlook add on top:
 *
 *   - folded lines (continuations begin with a space or tab)
 *   - date-only values, UTC timestamps (…Z), floating times and TZID=… times
 *   - RRULE (DAILY, WEEKLY with BYDAY, MONTHLY with BYMONTHDAY or an ordinal
 *     BYDAY, YEARLY; INTERVAL, COUNT, UNTIL), EXDATE and RDATE
 *   - RECURRENCE-ID overrides, which move or replace a single occurrence
 *   - STATUS:CANCELLED, which must not block anything
 *
 * Everything is reduced to whole calendar days in the listing's own time zone,
 * because a night is a local idea: 19:00 UTC on the 14th is already the 15th in
 * Shillong, and the guest arrives on the 15th.
 *
 * Expansion is bounded (see HORIZON_*, MAX_OCCURRENCES) so a hostile feed
 * saying "every day forever" costs a fixed amount of work.
 */
final class IcalParser
{
    private const HORIZON_PAST_DAYS = 2;
    private const HORIZON_FUTURE_DAYS = 800;   // a little over two years
    private const MAX_OCCURRENCES = 800;

    /** The handful of Windows zone names Outlook still emits, mapped to IANA. */
    private const WINDOWS_ZONES = [
        'India Standard Time' => 'Asia/Kolkata',
        'UTC' => 'UTC',
        'GMT Standard Time' => 'Europe/London',
        'Eastern Standard Time' => 'America/New_York',
        'Pacific Standard Time' => 'America/Los_Angeles',
        'Singapore Standard Time' => 'Asia/Singapore',
        'Arabian Standard Time' => 'Asia/Dubai',
        'Bangladesh Standard Time' => 'Asia/Dhaka',
        'Nepal Standard Time' => 'Asia/Kathmandu',
    ];

    private const DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    private DateTimeZone $zone;

    /**
     * @return list<array{uid: string, start: CarbonImmutable, end: CarbonImmutable, summary: ?string}>
     *         start is the first occupied night, end the (exclusive) check-out day, both at 00:00 local.
     */
    public function parse(string $raw, string $timezone = 'Asia/Kolkata'): array
    {
        $this->zone = $this->zoneFor($timezone) ?? new DateTimeZone('UTC');

        $raws = $this->readEvents($raw);

        $overrides = [];   // uid => [original local date => true], for RECURRENCE-ID
        foreach ($raws as $e) {
            if (isset($e['recurrence_id'])) {
                $overrides[$e['uid']][$e['recurrence_id']->toDateString()] = true;
            }
        }

        $out = [];

        foreach ($raws as $e) {
            if ($e['cancelled']) {
                continue;
            }

            $days = max(1, (int) $e['start']->diffInDays($e['end']));

            // An override is a plain one-off event.
            if (! isset($e['rrule']) && ! $e['rdates'] || isset($e['recurrence_id'])) {
                $out[] = $this->event($e['uid'], $e['start'], $days, $e['summary'] ?? null, isset($e['recurrence_id']));

                continue;
            }

            foreach ($this->occurrences($e) as $start) {
                $key = $start->toDateString();

                if (isset($e['exdates'][$key]) || isset($overrides[$e['uid']][$key])) {
                    continue;
                }

                $out[] = $this->event($e['uid'], $start, $days, $e['summary'] ?? null, true);
            }
        }

        return $out;
    }

    // ── reading ─────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function readEvents(string $raw): array
    {
        $events = [];
        $cur = null;

        foreach ($this->unfold($raw) as $line) {
            $upper = strtoupper($line);

            if ($upper === 'BEGIN:VEVENT') {
                $cur = ['exdates' => [], 'rdates' => [], 'cancelled' => false];

                continue;
            }

            if ($upper === 'END:VEVENT') {
                if ($cur !== null && isset($cur['start'])) {
                    $cur['uid'] ??= md5($cur['start']->toDateString().($cur['end'] ?? $cur['start'])->toDateString());
                    // No DTEND: a date-only event lasts a day; a timed one ends where it starts.
                    $cur['end'] ??= $cur['start']->addDay();

                    if ($cur['end']->lte($cur['start'])) {
                        $cur['end'] = $cur['start']->addDay();   // an event on a day blocks that night
                    }

                    $events[] = $cur;
                }
                $cur = null;

                continue;
            }

            if ($cur === null || ! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $parts = explode(';', $name);
            $property = strtoupper(array_shift($parts));
            $params = [];
            foreach ($parts as $p) {
                if (str_contains($p, '=')) {
                    [$k, $v] = explode('=', $p, 2);
                    $params[strtoupper($k)] = trim($v, '"');
                }
            }

            switch ($property) {
                case 'UID':
                    $cur['uid'] = mb_substr(trim($value), 0, 170);
                    break;
                case 'DTSTART':
                    $d = $this->date($value, $params);
                    if ($d === null) { $cur = null; continue 2; }   // malformed: drop the event, never guess
                    $cur['start'] = $d;
                    break;
                case 'DTEND':
                    $d = $this->date($value, $params);
                    if ($d === null) { $cur = null; continue 2; }
                    $cur['end'] = $d;
                    break;
                case 'DURATION':
                    $cur['duration'] = $value;
                    break;
                case 'SUMMARY':
                    $cur['summary'] = mb_substr(trim($value), 0, 120);
                    break;
                case 'STATUS':
                    $cur['cancelled'] = strtoupper(trim($value)) === 'CANCELLED';
                    break;
                case 'RRULE':
                    $cur['rrule'] = $this->rule($value);
                    break;
                case 'EXDATE':
                    foreach (explode(',', $value) as $v) {
                        if ($d = $this->date($v, $params)) {
                            $cur['exdates'][$d->toDateString()] = true;
                        }
                    }
                    break;
                case 'RDATE':
                    foreach (explode(',', $value) as $v) {
                        if ($d = $this->date($v, $params)) {
                            $cur['rdates'][] = $d;
                        }
                    }
                    break;
                case 'RECURRENCE-ID':
                    if ($d = $this->date($value, $params)) {
                        $cur['recurrence_id'] = $d;
                    }
                    break;
            }

            // DURATION stands in for DTEND (P2D, PT36H, P1W).
            if (isset($cur['start'], $cur['duration']) && ! isset($cur['end'])) {
                $cur['end'] = $this->addDuration($cur['start'], $cur['duration']);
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

    /**
     * One value to a local calendar day at 00:00 in the listing's zone.
     *
     * Date-only values are already local days. A timed value is placed in its
     * own zone (UTC for "Z", the TZID if known, else the listing's zone for a
     * floating time) and then converted, so the day it lands on is the day the
     * guest would experience.
     *
     * @param array<string, string> $params
     */
    private function date(string $value, array $params = []): ?CarbonImmutable
    {
        $value = trim($value);

        try {
            if (preg_match('/^(\d{8})$/', $value, $m)) {
                return CarbonImmutable::createFromFormat('!Ymd', $m[1], $this->zone)->startOfDay();
            }

            if (preg_match('/^(\d{8})T(\d{6})(Z?)$/', $value, $m)) {
                $source = $m[3] === 'Z'
                    ? new DateTimeZone('UTC')
                    : (isset($params['TZID']) ? ($this->zoneFor($params['TZID']) ?? $this->zone) : $this->zone);

                return CarbonImmutable::createFromFormat('!Ymd\THis', $m[1].'T'.$m[2], $source)
                    ->setTimezone($this->zone)
                    ->startOfDay();
            }

            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function zoneFor(string $name): ?DateTimeZone
    {
        $name = self::WINDOWS_ZONES[$name] ?? $name;

        try {
            return new DateTimeZone($name);
        } catch (\Throwable) {
            return null;
        }
    }

    private function addDuration(CarbonImmutable $start, string $iso): CarbonImmutable
    {
        if (! preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?)?$/i', trim($iso), $m)) {
            return $start->addDay();
        }

        $days = ((int) ($m[1] ?? 0)) * 7 + (int) ($m[2] ?? 0);
        $hours = (int) ($m[3] ?? 0);

        return $start->addDays($days + intdiv($hours, 24));
    }

    // ── recurrence ──────────────────────────────────────────────────────────

    /** @return array<string, string|list<string>> */
    private function rule(string $value): array
    {
        $rule = [];

        foreach (explode(';', $value) as $part) {
            if (! str_contains($part, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $part, 2);
            $rule[strtoupper($k)] = strtoupper(trim($v));
        }

        return $rule;
    }

    /**
     * Start days of every occurrence inside the window, in order.
     *
     * COUNT counts occurrences from the first one, before EXDATE removes any,
     * as the RFC says; so generation always starts at DTSTART, not at the window.
     *
     * @param array<string, mixed> $e
     * @return \Generator<int, CarbonImmutable>
     */
    private function occurrences(array $e): \Generator
    {
        $start = $e['start'];
        $from = CarbonImmutable::now($this->zone)->startOfDay()->subDays(self::HORIZON_PAST_DAYS);
        $to = CarbonImmutable::now($this->zone)->startOfDay()->addDays(self::HORIZON_FUTURE_DAYS);

        foreach ($e['rdates'] as $r) {
            if ($r->gte($from) && $r->lte($to)) {
                yield $r;
            }
        }

        $rule = $e['rrule'] ?? null;
        if ($rule === null) {
            return;
        }

        $freq = $rule['FREQ'] ?? '';
        $interval = max(1, (int) ($rule['INTERVAL'] ?? 1));
        $count = isset($rule['COUNT']) ? max(0, (int) $rule['COUNT']) : null;
        $until = isset($rule['UNTIL']) ? $this->date($rule['UNTIL']) : null;

        $made = 0;
        $guard = 0;

        foreach ($this->candidates($start, $freq, $interval, $rule) as $day) {
            // Bounded no matter what the feed says.
            if (++$guard > 20000 || $day->gt($to)) {
                return;
            }
            if ($until !== null && $day->gt($until)) {
                return;
            }
            if ($day->lt($start)) {
                continue;
            }

            $made++;
            if ($count !== null && $made > $count) {
                return;
            }
            if ($made > self::MAX_OCCURRENCES + 5000) {
                return;
            }

            if ($day->gte($from)) {
                yield $day;
            }
        }
    }

    /**
     * Candidate days, in order, from DTSTART onwards. Infinite for open-ended
     * rules; the caller stops it.
     *
     * @param array<string, string> $rule
     * @return \Generator<int, CarbonImmutable>
     */
    private function candidates(CarbonImmutable $start, string $freq, int $interval, array $rule): \Generator
    {
        $byDay = isset($rule['BYDAY']) ? array_filter(explode(',', $rule['BYDAY'])) : [];

        switch ($freq) {
            case 'DAILY':
                for ($d = $start;; $d = $d->addDays($interval)) {
                    yield $d;
                }
                // no break: the loop above never ends
            case 'WEEKLY':
                $weekdays = [];
                foreach ($byDay as $token) {
                    $weekdays[] = self::DAYS[substr($token, -2)] ?? null;
                }
                $weekdays = array_values(array_unique(array_filter($weekdays))) ?: [$start->dayOfWeekIso];
                sort($weekdays);

                $weekStart = $start->subDays($start->dayOfWeekIso - 1);   // Monday, the RFC's default WKST
                for ($w = $weekStart;; $w = $w->addWeeks($interval)) {
                    foreach ($weekdays as $iso) {
                        yield $w->addDays($iso - 1);
                    }
                }
                // no break
            case 'MONTHLY':
                $monthDays = isset($rule['BYMONTHDAY']) ? array_map('intval', explode(',', $rule['BYMONTHDAY'])) : [];
                for ($m = $start->startOfMonth();; $m = $m->addMonthsNoOverflow($interval)) {
                    $days = [];

                    if ($byDay !== []) {
                        foreach ($byDay as $token) {
                            array_push($days, ...$this->nthWeekdays($m, $token));
                        }
                    } else {
                        foreach ($monthDays ?: [$start->day] as $dom) {
                            $dom = $dom < 0 ? $m->daysInMonth + 1 + $dom : $dom;
                            if ($dom >= 1 && $dom <= $m->daysInMonth) {   // 31st in a 30-day month simply does not happen
                                $days[] = $m->day($dom);
                            }
                        }
                    }

                    usort($days, fn ($a, $b) => $a <=> $b);
                    foreach ($days as $d) {
                        yield $d;
                    }
                }
                // no break
            case 'YEARLY':
                for ($y = 0;; $y += $interval) {
                    $d = $start->addYearsNoOverflow($y);
                    // 29 February only exists in leap years; skip the others instead of sliding to 28 Feb.
                    if ($d->month === $start->month && $d->day === $start->day) {
                        yield $d;
                    }
                }
        }

        // An unknown FREQ (SECONDLY, HOURLY…) is meaningless for nights: just the first day.
        yield $start;
    }

    /**
     * "2TU" is the second Tuesday of the month, "-1FR" the last Friday, bare "MO" every Monday.
     *
     * @return list<CarbonImmutable>
     */
    private function nthWeekdays(CarbonImmutable $month, string $token): array
    {
        if (! preg_match('/^([+-]?\d+)?([A-Z]{2})$/', $token, $m) || ! isset(self::DAYS[$m[2]])) {
            return [];
        }

        $iso = self::DAYS[$m[2]];
        $all = [];
        for ($d = $month->startOfMonth(); $d->month === $month->month; $d = $d->addDay()) {
            if ($d->dayOfWeekIso === $iso) {
                $all[] = $d;
            }
        }

        if (($m[1] ?? '') === '') {
            return $all;
        }

        $n = (int) $m[1];
        $pick = $n > 0 ? ($all[$n - 1] ?? null) : ($all[count($all) + $n] ?? null);

        return $pick ? [$pick] : [];
    }

    /** @return array{uid: string, start: CarbonImmutable, end: CarbonImmutable, summary: ?string} */
    private function event(string $uid, CarbonImmutable $start, int $days, ?string $summary, bool $suffix): array
    {
        return [
            // Each occurrence needs its own id, or a feed's sync could not tell them apart.
            'uid' => $suffix ? mb_substr($uid, 0, 170).'#'.$start->format('Ymd') : $uid,
            'start' => $start,
            'end' => $start->addDays($days),
            'summary' => $summary,
        ];
    }
}
