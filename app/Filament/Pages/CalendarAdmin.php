<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Filament\Concerns\UploadsCsv;
use App\Support\Csv;
use App\Models\CalendarFeed;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Services\Calendar\CalendarService;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
    use UploadsCsv;

    public const UPLOAD_COLUMNS = ['listing_id', 'from', 'to', 'reason'];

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

        [$blocked, $skipped] = self::blockNights($listing, $start, $end, $this->reason);

        Notification::make()
            ->title("{$blocked} nights blocked")
            ->body($skipped > 0 ? "{$skipped} were already unavailable and were left alone." : null)
            ->success()
            ->send();

        $this->reason = '';
    }

    /**
     * Blocks each free night from $start to $end. A night that is already
     * taken, by a guest or anything else, is left exactly as it is.
     *
     * @return array{0: int, 1: int} [blocked, skipped]
     */
    public static function blockNights(Listing $listing, CarbonImmutable $start, CarbonImmutable $end, string $reason): array
    {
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
            new: ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'nights' => $blocked],
            reason: $reason);

        return [$blocked, $skipped];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('downloadCsv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn () => Csv::canDownload(false))
                ->action(fn () => $this->downloadCsv()),
            $this->csvUploadAction(
                name: 'uploadBlockedDates',
                label: 'Upload blocked dates',
                help: 'One row per date range to close: listing_id, from and to (YYYY-MM-DD, both nights included, '
                    .'a year at most) and the reason. Nights already taken, by a guest or anything else, are left '
                    .'as they are. This can only close nights; it never opens one.',
                columns: self::UPLOAD_COLUMNS,
                example: [[(string) ($this->listingId ?? 1), now()->addDays(7)->toDateString(),
                    now()->addDays(9)->toDateString(), 'Owner using the house']],
                canUse: fn () => static::canAccess(),
                saveRow: fn (array $row) => self::blockRow($row),
            ),
        ];
    }

    /** Every taken night from today for a year, across live listings. */
    public function downloadCsv(): StreamedResponse
    {
        abort_unless(Csv::canDownload(false), 403);

        $nights = ListingNight::query()
            ->whereBetween('night', [now()->toDateString(), now()->addYear()->toDateString()])
            ->whereHas('listing', fn ($q) => $q->approved())
            ->with(['listing:id,title,city', 'booking:id,reference', 'calendarFeed:id,name'])
            ->orderBy('listing_id')->orderBy('night')
            ->limit(Csv::MAX_ROWS)
            ->get();

        Audit::record('export.csv', label: 'Calendars', new: ['rows' => $nights->count()]);

        return Csv::download('calendars-'.now()->format('Y-m-d-His').'.csv',
            ['listing_id', 'listing', 'city', 'night', 'taken_by', 'booking', 'calendar_feed'],
            $nights->map(fn (ListingNight $n) => [
                $n->listing_id, $n->listing?->title, $n->listing?->city,
                CarbonImmutable::parse($n->night)->toDateString(), $n->source,
                $n->booking?->reference, $n->calendarFeed?->name,
            ]));
    }

    /** @param array<string, string> $row */
    public static function blockRow(array $row): void
    {
        $data = Validator::make($row, [
            'listing_id' => ['required', 'integer', Rule::exists('listings', 'id')],
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ])->validate();

        $listing = Listing::query()->approved()->find((int) $data['listing_id']);

        if ($listing === null) {
            throw ValidationException::withMessages(['listing_id' => "Listing {$data['listing_id']} is not live."]);
        }

        $start = CarbonImmutable::parse($data['from']);
        $end = CarbonImmutable::parse($data['to']);

        if ($start->diffInDays($end) > 365) {
            throw ValidationException::withMessages(['to' => 'A year at most per row.']);
        }

        self::blockNights($listing, $start, $end, $data['reason']);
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
