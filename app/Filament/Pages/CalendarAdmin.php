<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Models\CalendarFeed;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Services\Calendar\CalendarService;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Calendar administration.
 *
 * One rule shapes this whole screen: staff may add or remove a block, but may
 * not free a night a guest has paid for. Releasing that night here would leave
 * the booking intact while the room is sold again, and the guest would find out
 * on arrival. Cancelling through the booking refunds them and tells them why.
 */
class CalendarAdmin extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationGroup = AdminNavigation::PROPERTIES;

    protected static ?string $navigationLabel = 'Calendars';

    protected static ?int $navigationSort = 40;

    protected static string $view = 'filament.pages.calendar-admin';

    public ?int $listingId = null;

    public string $from = '';

    public string $to = '';

    public string $reason = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public function mount(): void
    {
        $this->listingId = Listing::query()->approved()->value('id');
    }

    public function getListingsProperty(): Collection
    {
        return Listing::query()
            ->approved()
            ->orderBy('city')->orderBy('title')
            ->get(['id', 'title', 'city']);
    }

    public function getListingProperty(): ?Listing
    {
        return $this->listingId
            ? Listing::query()->with('calendarFeeds')->find($this->listingId)
            : null;
    }

    /** @return Collection<string, ListingNight> */
    public function getNightsProperty(): Collection
    {
        if (! $this->listing) {
            return collect();
        }

        return ListingNight::query()
            ->where('listing_id', $this->listing->id)
            ->whereBetween('night', [now()->startOfMonth(), now()->addMonths(5)->endOfMonth()])
            ->with(['booking:id,reference,status', 'calendarFeed:id,name'])
            ->get()
            ->keyBy(fn (ListingNight $night) => CarbonImmutable::parse($night->night)->toDateString());
    }

    /** Feeds that failed, or have not reported in, across every listing. */
    public function getFailingFeedsProperty(): Collection
    {
        return CalendarFeed::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNotNull('last_error')
                ->orWhereNull('last_synced_at')
                ->orWhere('last_synced_at', '<', now()->subHours(6)))
            ->with('listing:id,title')
            ->get();
    }

    /**
     * Conflicts worth a human's attention: a night an external calendar claims
     * that we have already sold. The importer skips these rather than
     * overwriting, so they sit here until somebody decides.
     */
    public function getConflictsProperty(): Collection
    {
        if (! $this->listing) {
            return collect();
        }

        return ListingNight::query()
            ->where('listing_id', $this->listing->id)
            ->where('source', 'booking')
            ->whereDate('night', '>=', now())
            ->whereExists(fn ($query) => $query->selectRaw(1)
                ->from('calendar_feeds')
                ->whereColumn('calendar_feeds.listing_id', 'listing_nights.listing_id')
                ->where('calendar_feeds.is_active', true))
            ->with('booking:id,reference')
            ->get()
            ->filter(fn (ListingNight $night) => $night->booking !== null)
            ->take(20);
    }

    public function blockRange(): void
    {
        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ], [], ['reason' => 'reason']);

        $listing = $this->listing;
        abort_unless($listing !== null, 404);

        $start = CarbonImmutable::parse($this->from);
        $end = CarbonImmutable::parse($this->to);

        if ($start->diffInDays($end) > 365) {
            Notification::make()->title('Block a year at most')->danger()->send();

            return;
        }

        $blocked = 0;
        $skipped = 0;

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $existing = ListingNight::query()
                ->where('listing_id', $listing->id)
                ->whereDate('night', $day->toDateString())
                ->first();

            if ($existing) {
                $skipped++;

                continue;
            }

            ListingNight::query()->create([
                'listing_id' => $listing->id,
                'night' => $day->toDateString(),
                'source' => 'host_block',
            ]);
            $blocked++;
        }

        Audit::record('calendar.force_blocked', $listing,
            new: ['from' => $this->from, 'to' => $this->to, 'nights' => $blocked],
            reason: $this->reason);

        Notification::make()
            ->title("{$blocked} nights blocked")
            ->body($skipped > 0 ? "{$skipped} were already unavailable and were left alone." : null)
            ->success()
            ->send();

        $this->reason = '';
    }

    /** Removes a block. Refuses on a night held by a paid booking. */
    public function release(string $date): void
    {
        $listing = $this->listing;
        abort_unless($listing !== null, 404);

        $night = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereDate('night', $date)
            ->first();

        if ($night === null) {
            return;
        }

        if ($night->source === 'booking') {
            Notification::make()
                ->title('That night is sold')
                ->body('Cancel the booking itself so the guest is refunded and told why. Freeing the night '
                    .'here would leave them with a reservation and no room.')
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $source = $night->source;
        $night->delete();

        Audit::record('calendar.released', $listing,
            new: ['night' => $date, 'was' => $source],
            reason: 'Released by staff from the calendar screen');

        Notification::make()
            ->title('Night opened')
            ->body($source === 'ical'
                ? 'This came from an imported calendar and will return on the next sync unless it is '
                    .'removed on the other platform.'
                : null)
            ->success()
            ->send();
    }

    public function syncFeed(int $feedId, CalendarService $calendars): void
    {
        $feed = CalendarFeed::query()->findOrFail($feedId);

        try {
            $result = $calendars->import($feed);

            Notification::make()
                ->title($feed->name.' synced')
                ->body("{$result['events']} events, {$result['blocked']} blocked, "
                    ."{$result['released']} released"
                    .($result['skipped'] > 0 ? ", {$result['skipped']} clashed with our own bookings" : ''))
                ->success()
                ->send();
        } catch (Throwable $e) {
            $calendars->recordFailure($feed, $e);

            Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();
        }
    }
}
