<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Calendar\IcalParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class IcalParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-18 09:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function cal(string ...$events): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".implode("\r\n", $events)."\r\nEND:VCALENDAR\r\n";
    }

    private function vevent(string ...$lines): string
    {
        return "BEGIN:VEVENT\r\n".implode("\r\n", $lines)."\r\nEND:VEVENT";
    }

    /** @return list<string> start dates of all parsed events */
    private function starts(array $events): array
    {
        return array_map(fn ($e) => $e['start']->toDateString(), $events);
    }

    public function test_plain_all_day_event_with_folded_summary(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:abc@airbnb',
            'DTSTART;VALUE=DATE:20270310',
            'DTEND;VALUE=DATE:20270313',
            'SUMMARY:Reserved for a very long',
            ' name',
        )));

        $this->assertCount(1, $events);
        $this->assertSame('abc@airbnb', $events[0]['uid']);
        $this->assertSame('2027-03-10', $events[0]['start']->toDateString());
        $this->assertSame('2027-03-13', $events[0]['end']->toDateString());   // checkout day, not a night
        $this->assertSame('Reserved for a very longname', $events[0]['summary']);
    }

    public function test_utc_timestamp_lands_on_the_local_day(): void
    {
        // 19:00 UTC on the 14th is 00:30 on the 15th in Shillong.
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:u1', 'DTSTART:20270314T190000Z', 'DTEND:20270316T060000Z',
        )), 'Asia/Kolkata');

        $this->assertSame('2027-03-15', $events[0]['start']->toDateString());
        $this->assertSame('2027-03-16', $events[0]['end']->toDateString());
    }

    public function test_tzid_is_converted_into_the_listing_zone(): void
    {
        // 22:00 in New York is 07:30 the next day in India.
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:u2', 'DTSTART;TZID=America/New_York:20270314T220000', 'DTEND;TZID=America/New_York:20270317T100000',
        )), 'Asia/Kolkata');

        $this->assertSame('2027-03-15', $events[0]['start']->toDateString());
        $this->assertSame('2027-03-17', $events[0]['end']->toDateString());
    }

    public function test_windows_zone_names_are_understood(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:u3', 'DTSTART;TZID=India Standard Time:20270314T230000', 'DTEND;TZID=India Standard Time:20270316T100000',
        )), 'UTC');

        // 23:00 IST is 17:30 UTC the same day.
        $this->assertSame('2027-03-14', $events[0]['start']->toDateString());
    }

    public function test_an_unknown_zone_falls_back_to_the_listing_zone_instead_of_dropping_the_block(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:u4', 'DTSTART;TZID=Mars/Olympus:20270314T100000', 'DTEND;TZID=Mars/Olympus:20270316T100000',
        )), 'Asia/Kolkata');

        $this->assertCount(1, $events);
        $this->assertSame('2027-03-14', $events[0]['start']->toDateString());
    }

    public function test_a_same_day_timed_event_still_blocks_that_night(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:u5', 'DTSTART:20270314T100000', 'DTEND:20270314T150000',
        )));

        $this->assertSame('2027-03-14', $events[0]['start']->toDateString());
        $this->assertSame('2027-03-15', $events[0]['end']->toDateString());
    }

    public function test_weekly_rule_with_byday_count_and_exdate(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:w1',
            'DTSTART;VALUE=DATE:20270305',   // a Friday
            'DTEND;VALUE=DATE:20270306',
            'RRULE:FREQ=WEEKLY;BYDAY=FR,SA;COUNT=6',
            'EXDATE;VALUE=DATE:20270313',
        )));

        // Fri 5, Sat 6, Fri 12, [Sat 13 excluded], Fri 19, Sat 20
        $this->assertSame(['2027-03-05', '2027-03-06', '2027-03-12', '2027-03-19', '2027-03-20'], $this->starts($events));
        $this->assertSame('w1#20270305', $events[0]['uid']);
    }

    public function test_every_other_week(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:w2', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270302',
            'RRULE:FREQ=WEEKLY;INTERVAL=2;COUNT=3',
        )));

        $this->assertSame(['2027-03-01', '2027-03-15', '2027-03-29'], $this->starts($events));
    }

    public function test_monthly_second_tuesday_and_last_friday(): void
    {
        $second = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:m1', 'DTSTART;VALUE=DATE:20270309', 'DTEND;VALUE=DATE:20270310',
            'RRULE:FREQ=MONTHLY;BYDAY=2TU;COUNT=3',
        )));
        $this->assertSame(['2027-03-09', '2027-04-13', '2027-05-11'], $this->starts($second));

        $last = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:m2', 'DTSTART;VALUE=DATE:20270326', 'DTEND;VALUE=DATE:20270327',
            'RRULE:FREQ=MONTHLY;BYDAY=-1FR;COUNT=3',
        )));
        $this->assertSame(['2027-03-26', '2027-04-30', '2027-05-28'], $this->starts($last));
    }

    public function test_monthly_on_the_31st_skips_short_months(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:m3', 'DTSTART;VALUE=DATE:20270131', 'DTEND;VALUE=DATE:20270201',
            'RRULE:FREQ=MONTHLY;COUNT=4',
        )));

        // Feb has no 31st; the RFC says that month simply has no occurrence.
        $this->assertSame(['2027-01-31', '2027-03-31', '2027-05-31', '2027-07-31'], $this->starts($events));
    }

    public function test_multi_night_recurring_event_keeps_its_length(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:d1', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270304',
            'RRULE:FREQ=MONTHLY;COUNT=2',
        )));

        $this->assertSame('2027-03-04', $events[0]['end']->toDateString());
        $this->assertSame('2027-04-04', $events[1]['end']->toDateString());
    }

    public function test_until_is_inclusive(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:d2', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270302',
            'RRULE:FREQ=DAILY;UNTIL=20270303',
        )));

        $this->assertSame(['2027-03-01', '2027-03-02', '2027-03-03'], $this->starts($events));
    }

    public function test_recurrence_id_override_replaces_one_occurrence(): void
    {
        $events = (new IcalParser)->parse($this->cal(
            $this->vevent('UID:r1', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270302', 'RRULE:FREQ=WEEKLY;COUNT=3'),
            // The 8 March occurrence was moved to the 10th.
            $this->vevent('UID:r1', 'RECURRENCE-ID;VALUE=DATE:20270308', 'DTSTART;VALUE=DATE:20270310', 'DTEND;VALUE=DATE:20270311'),
        ));

        $starts = $this->starts($events);
        sort($starts);
        $this->assertSame(['2027-03-01', '2027-03-10', '2027-03-15'], $starts);
    }

    public function test_cancelled_events_block_nothing(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:c1', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270304', 'STATUS:CANCELLED',
        )));

        $this->assertSame([], $events);
    }

    public function test_an_endless_rule_is_bounded(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:inf', 'DTSTART;VALUE=DATE:20200101', 'DTEND;VALUE=DATE:20200102', 'RRULE:FREQ=DAILY',
        )));

        // Roughly two years ahead and nothing from the past, whatever the feed asks.
        $this->assertLessThanOrEqual(805, count($events));
        $this->assertGreaterThan(700, count($events));
        $this->assertGreaterThanOrEqual('2026-11-16', $events[0]['start']->toDateString());
    }

    public function test_a_rule_that_started_long_ago_still_counts_from_dtstart(): void
    {
        // COUNT=3 from 2020 is long over: nothing may appear in 2026 or later.
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:old', 'DTSTART;VALUE=DATE:20200101', 'DTEND;VALUE=DATE:20200102', 'RRULE:FREQ=DAILY;COUNT=3',
        )));

        $this->assertSame([], $events);
    }

    public function test_yearly_on_29_february_only_happens_in_leap_years(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:y1', 'DTSTART;VALUE=DATE:20280229', 'DTEND;VALUE=DATE:20280301', 'RRULE:FREQ=YEARLY;COUNT=2',
        )));

        // 2029 has no 29 February, so there is no occurrence there (and not one sliding to the 28th).
        // The next real one, in 2032, is past the two-year horizon.
        $this->assertSame(['2028-02-29'], $this->starts($events));
    }

    public function test_duration_replaces_dtend(): void
    {
        $events = (new IcalParser)->parse($this->cal($this->vevent(
            'UID:du', 'DTSTART;VALUE=DATE:20270301', 'DURATION:P3D',
        )));

        $this->assertSame('2027-03-04', $events[0]['end']->toDateString());
    }

    public function test_malformed_dates_drop_the_event(): void
    {
        $events = (new IcalParser)->parse($this->cal(
            $this->vevent('UID:bad', 'DTSTART:not-a-date', 'DTEND:20270304'),
            $this->vevent('UID:ok', 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270302'),
        ));

        $this->assertSame(['ok'], array_column($events, 'uid'));
    }
}
