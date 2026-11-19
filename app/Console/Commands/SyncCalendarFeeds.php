<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CalendarFeed;
use App\Services\Calendar\CalendarService;
use Illuminate\Console\Command;
use Throwable;

class SyncCalendarFeeds extends Command
{
    protected $signature = 'calendar:sync {--feed= : Only this feed id} {--force : Ignore each feed\'s interval}';

    protected $description = 'Pull external calendars and block the nights they claim';

    public function handle(CalendarService $calendars): int
    {
        $forced = $this->option('feed') !== null || $this->option('force');

        $feeds = CalendarFeed::query()
            ->where('is_active', true)
            ->when($this->option('feed'), fn ($query, $id) => $query->whereKey($id))
            ->with('listing')
            ->get()
            // Each feed has its own interval, and a failing one is backed off.
            ->filter(fn (CalendarFeed $feed) => $forced || $feed->isDue())
            ->values();

        if ($feeds->isEmpty()) {
            $this->info('Nothing due. Use --force to sync regardless of interval.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($feeds as $feed) {
            try {
                $result = $calendars->import($feed);

                $this->line(sprintf(
                    '%-24s %3d events · %3d blocked · %3d released%s',
                    str($feed->listing->title ?? 'Listing')->limit(22),
                    $result['events'],
                    $result['blocked'],
                    $result['released'],
                    $result['skipped'] > 0 ? ' · '.$result['skipped'].' clashed with our own bookings' : '',
                ));
            } catch (Throwable $e) {
                $failed++;
                $calendars->recordFailure($feed, $e);
                $this->error(sprintf('%-24s %s', str($feed->name)->limit(22), $e->getMessage()));
            }
        }

        // A failing feed is a double-booking waiting to happen, so it is loud.
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
