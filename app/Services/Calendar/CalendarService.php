<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\CalendarFeed;
use App\Models\Listing;
use App\Models\ListingNight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Two-way calendar sync.
 *
 * Importing stops a host being double-booked when the same room is listed on
 * Airbnb or Booking.com. Exporting lets those sites see our bookings.
 *
 * The rule that matters: an imported block can never displace a real booking.
 * Our own bookings own their nights, and a clashing external event is reported
 * rather than forced through, because the guest who paid has the stronger claim.
 */
final class CalendarService
{
    public function __construct(private readonly IcalParser $parser) {}

    /** @return array{events: int, blocked: int, released: int, skipped: int} */
    public function import(CalendarFeed $feed): array
    {
        $response = Http::timeout(20)
            ->withHeaders(['User-Agent' => 'UrbanBNB calendar sync'])
            ->get($feed->url);

        if ($response->failed()) {
            throw new \RuntimeException('The calendar could not be fetched (HTTP '.$response->status().').');
        }

        $body = $response->body();

        if (! str_contains(strtoupper($body), 'BEGIN:VCALENDAR')) {
            throw new \RuntimeException('That address did not return a calendar file.');
        }

        $events = $this->parser->parse($body, (string) ($feed->listing?->timezone ?? 'Asia/Kolkata'));
        $wanted = $this->nightsFromEvents($events);

        return DB::transaction(function () use ($feed, $wanted, $events) {
            $existing = ListingNight::query()
                ->where('calendar_feed_id', $feed->id)
                ->get()
                ->keyBy(fn (ListingNight $night) => $night->night->toDateString());

            $blocked = 0;
            $skipped = 0;

            foreach ($wanted as $date => $uid) {
                if ($existing->has($date)) {
                    continue;
                }

                // Taken by one of our own bookings, or by a different feed.
                $taken = ListingNight::query()
                    ->where('listing_id', $feed->listing_id)
                    ->whereDate('night', $date)
                    ->exists();

                if ($taken) {
                    $skipped++;

                    continue;
                }

                ListingNight::query()->create([
                    'listing_id' => $feed->listing_id,
                    'night' => $date,
                    'booking_id' => null,
                    'calendar_feed_id' => $feed->id,
                    'external_uid' => $uid,
                    'source' => 'ical',
                ]);
                $blocked++;
            }

            // Anything this feed blocked before but no longer lists has been
            // cancelled on the other platform, so the night goes back on sale.
            $released = 0;

            foreach ($existing as $date => $night) {
                if (! array_key_exists($date, $wanted)) {
                    $night->delete();
                    $released++;
                }
            }

            $feed->forceFill([
                'last_synced_at' => now(),
                'last_attempted_at' => now(),
                'last_event_count' => count($events),
                'last_error' => null,
                'consecutive_failures' => 0,
            ])->save();

            return ['events' => count($events), 'blocked' => $blocked, 'released' => $released, 'skipped' => $skipped];
        });
    }

    public function recordFailure(CalendarFeed $feed, Throwable $e): void
    {
        $feed->forceFill([
            'last_error' => mb_substr($e->getMessage(), 0, 280),
            'last_attempted_at' => now(),
            'consecutive_failures' => $feed->consecutive_failures + 1,
        ])->save();

        Log::warning('Calendar sync failed', [
            'feed' => $feed->id,
            'listing' => $feed->listing_id,
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * DTEND in a booking calendar is the checkout day, which is not an occupied
     * night. Blocking it would lose the host a legitimate same-day booking.
     *
     * @param  list<array{uid:string, start:CarbonImmutable, end:CarbonImmutable, summary:?string}>  $events
     * @return array<string, string> date => uid
     */
    private function nightsFromEvents(array $events): array
    {
        $nights = [];
        $horizon = CarbonImmutable::now()->subDay();
        $limit = CarbonImmutable::now()->addYears(2);

        foreach ($events as $event) {
            for ($day = $event['start']; $day->lt($event['end']); $day = $day->addDay()) {
                if ($day->lt($horizon) || $day->gt($limit)) {
                    continue;
                }

                $nights[$day->toDateString()] = $event['uid'];
            }
        }

        return $nights;
    }

    /** The listing's own calendar, for other platforms to subscribe to. */
    public function export(Listing $listing): string
    {
        $nights = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereDate('night', '>=', now()->subMonths(2))
            ->orderBy('night')
            ->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//UrbanBNB//Listing Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$this->escape($listing->title),
        ];

        foreach ($this->groupIntoRuns($nights) as $run) {
            [$start, $end, $source] = $run;

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$start->format('Ymd').'-'.$listing->public_id.'@urbanbnb.in';
            $lines[] = 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTSTART;VALUE=DATE:'.$start->format('Ymd');
            // DTEND is exclusive: the morning after the last occupied night.
            $lines[] = 'DTEND;VALUE=DATE:'.$end->addDay()->format('Ymd');
            $lines[] = 'SUMMARY:'.($source === 'booking' ? 'Booked' : 'Not available');
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        // RFC 5545 wants CRLF line endings; some parsers are strict about it.
        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * Consecutive nights become one event, which is what every other platform
     * publishes and what keeps the file small.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}>
     */
    private function groupIntoRuns($nights): array
    {
        $runs = [];
        $start = null;
        $previous = null;
        $source = null;

        foreach ($nights as $night) {
            $date = CarbonImmutable::parse($night->night);

            if ($start === null) {
                $start = $previous = $date;
                $source = $night->source;

                continue;
            }

            if ($date->diffInDays($previous) === 1 && $night->source === $source) {
                $previous = $date;

                continue;
            }

            $runs[] = [$start, $previous, $source];
            $start = $previous = $date;
            $source = $night->source;
        }

        if ($start !== null) {
            $runs[] = [$start, $previous, $source];
        }

        return $runs;
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }
}
