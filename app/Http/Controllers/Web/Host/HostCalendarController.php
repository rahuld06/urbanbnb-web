<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingNight;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The host's own calendar: blocking and opening dates by hand.
 *
 * Blocks are rows in listing_nights with source 'host_block', the same table
 * bookings use. That is deliberate: one table decides availability, so a block
 * and a booking cannot disagree, and the unique key makes a clash impossible.
 */
class HostCalendarController extends Controller
{
    public function show(Request $request, Listing $listing): View
    {
        $this->authorize('manage', $listing);

        $start = CarbonImmutable::today()->startOfMonth();
        $end = $start->addMonths(5)->endOfMonth();

        $nights = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereBetween('night', [$start, $end])
            ->with('booking:id,reference,status,customer_id')
            ->get()
            ->keyBy(fn (ListingNight $night) => CarbonImmutable::parse($night->night)->toDateString());

        return view('host.calendar-manage', [
            'listing' => $listing,
            'nights' => $nights,
            'months' => collect(range(0, 5))->map(fn (int $i) => $start->addMonths($i)),
        ]);
    }

    /**
     * Every property on one timeline, 60 days across.
     *
     * The view a host with several places actually wants: which rooms are empty
     * next week, read in one glance rather than six separate calendars.
     */
    public function all(Request $request): View
    {
        $listings = $request->user()->listings()
            ->whereIn('status', ['approved', 'pending_approval'])
            ->orderBy('city')->orderBy('title')
            ->get();

        $start = CarbonImmutable::today();
        $end = $start->addDays(59);

        $nights = ListingNight::query()
            ->whereIn('listing_id', $listings->pluck('id'))
            ->whereBetween('night', [$start, $end])
            ->get()
            ->groupBy('listing_id')
            ->map(fn ($rows) => $rows->keyBy(
                fn (ListingNight $night) => CarbonImmutable::parse($night->night)->toDateString(),
            ));

        return view('host.calendar-all', [
            'listings' => $listings,
            'nights' => $nights,
            'days' => collect(range(0, 59))->map(fn (int $i) => $start->addDays($i)),
        ]);
    }

    public function block(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['nullable', 'string', 'max:120'],
        ], [
            'from.after_or_equal' => 'You cannot block a date in the past.',
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);

        if ($from->diffInDays($to) > 365) {
            return back()->with('error', 'Block at most a year at a time.');
        }

        $blocked = 0;
        $taken = [];

        DB::transaction(function () use ($listing, $from, $to, &$blocked, &$taken) {
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $existing = ListingNight::query()
                    ->where('listing_id', $listing->id)
                    ->whereDate('night', $day->toDateString())
                    ->first();

                if ($existing) {
                    // A guest has paid for this night. It is not yours to take back.
                    if ($existing->source === 'booking') {
                        $taken[] = $day->format('j M');
                    }

                    continue;
                }

                ListingNight::query()->create([
                    'listing_id' => $listing->id,
                    'night' => $day->toDateString(),
                    'source' => 'host_block',
                ]);
                $blocked++;
            }
        });

        $message = $blocked === 0
            ? 'Nothing to block: those nights were already unavailable.'
            : $blocked.' '.str('night')->plural($blocked).' blocked.';

        if ($taken !== []) {
            return back()->with('warning', $message.' These nights have paid bookings and were left alone: '
                .implode(', ', array_slice($taken, 0, 8)).(count($taken) > 8 ? '…' : '').
                ' To cancel a booking, use the request on your bookings page so the guest is refunded properly.');
        }

        \App\Support\Audit::record('calendar.blocked', $listing,
            new: ['from' => $data['from'], 'to' => $data['to'], 'nights' => $blocked], reason: $data['reason'] ?? null);

        return back()->with('status', $message);
    }

    public function unblock(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Only the host's own blocks are removed: bookings and calendar imports
        // are not the host's to clear from here.
        $removed = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->where('source', 'host_block')
            ->whereBetween('night', [$data['from'], $data['to']])
            ->delete();

        return back()->with('status', $removed === 0
            ? 'No blocked nights in that range. Nights held by a booking or an imported calendar are not removed here.'
            : $removed.' '.str('night')->plural($removed).' opened again.');
    }

    /**
     * A reservation the host took directly: a friend staying, a walk-in, a
     * booking from another site without iCal.
     *
     * This is a block with a name on it, not a booking. No money moves, no
     * invoice is raised and no payout is owed, because none of that happened
     * here. Pretending otherwise would put a phantom entry in the ledger.
     */
    public function reserve(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after:from'],
            'guest_name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:120'],
        ], [
            'to.after' => 'The leaving date must be after the arrival date.',
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        $taken = [];
        $added = 0;

        DB::transaction(function () use ($listing, $from, $to, $data, &$added, &$taken) {
            // Nights, not days: the night they leave is not occupied.
            for ($day = $from; $day->lt($to); $day = $day->addDay()) {
                $exists = ListingNight::query()
                    ->where('listing_id', $listing->id)
                    ->whereDate('night', $day->toDateString())
                    ->exists();

                if ($exists) {
                    $taken[] = $day->format('j M');

                    continue;
                }

                ListingNight::query()->create([
                    'listing_id' => $listing->id,
                    'night' => $day->toDateString(),
                    'source' => 'manual',
                    'guest_name' => $data['guest_name'],
                    'label' => $data['note'] ?? null,
                ]);
                $added++;
            }
        });

        if ($taken !== []) {
            return back()->with('warning', $added.' nights reserved for '.$data['guest_name']
                .'. These were already taken and were left alone: '.implode(', ', array_slice($taken, 0, 8)).'.');
        }

        return back()->with('status', $added.' '.str('night')->plural($added)
            .' reserved for '.$data['guest_name'].'.');
    }

    /** One date, toggled from the grid. */
    public function toggle(Request $request, Listing $listing): JsonResponse|RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'night' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $existing = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereDate('night', $data['night'])
            ->first();

        if ($existing === null) {
            ListingNight::query()->create([
                'listing_id' => $listing->id,
                'night' => $data['night'],
                'source' => 'host_block',
            ]);

            if ($request->expectsJson()) {
                return response()->json(['blocked' => true]);
            }

            return back()->with('status', 'Blocked '.CarbonImmutable::parse($data['night'])->format('j M').'.');
        }

        // The instant button only blocks and opens. A page left open must not release a reservation added since.
        abort_if($request->expectsJson() && $existing->source !== 'host_block', 422,
            'That night has changed since you opened this page. Refresh to see it.');

        if (! in_array($existing->source, ['host_block', 'manual', 'preparation'], true)) {
            return back()->with('error', $existing->source === 'booking'
                ? 'That night has a paid booking. Cancel the booking itself if you need to release it.'
                : 'That night came from an imported calendar. Remove it on the other platform, or disconnect the feed.');
        }

        $existing->delete();

        if ($request->expectsJson()) {
            return response()->json(['blocked' => false]);
        }

        return back()->with('status', 'Opened '.CarbonImmutable::parse($data['night'])->format('j M').'.');
    }
}
