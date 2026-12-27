<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Models\CalendarFeed;
use App\Models\Listing;
use App\Services\Calendar\CalendarService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class CalendarFeedController extends Controller
{
    public function index(Request $request): View
    {
        return view('host.calendar', [
            'listings' => $request->user()->listings()
                ->with(['calendarFeeds', 'nights' => fn ($query) => $query->whereDate('night', '>=', now())])
                ->get(),
        ]);
    }

    public function store(Request $request, Listing $listing, CalendarService $calendars): RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'url', 'max:2048', 'starts_with:http://,https://,webcal://'],
            'sync_interval_minutes' => ['nullable', 'integer', 'in:15,30,60,180,360'],
        ], [], ['url' => 'calendar address']);

        if ($listing->calendarFeeds()->count() >= 5) {
            return back()->with('error', 'Five calendars per place is the limit.');
        }

        $feed = $listing->calendarFeeds()->create([
            // webcal:// is the same file over https, which is what every platform means.
            'url' => str_replace('webcal://', 'https://', $data['url']),
            'name' => $data['name'],
            'sync_interval_minutes' => $data['sync_interval_minutes'] ?? 60,
        ]);

        try {
            $result = $calendars->import($feed);

            return back()->with('status', sprintf(
                '%s connected. %d nights blocked%s.',
                $feed->name,
                $result['blocked'],
                $result['skipped'] > 0
                    ? ', '.$result['skipped'].' already taken by bookings here'
                    : '',
            ));
        } catch (Throwable $e) {
            $calendars->recordFailure($feed, $e);

            return back()->with('error', 'Saved, but the first sync failed: '.$e->getMessage());
        }
    }

    public function sync(Request $request, CalendarFeed $feed, CalendarService $calendars): RedirectResponse
    {
        $this->authorize('manage', $feed->listing);

        try {
            $result = $calendars->import($feed);

            return back()->with('status', "Synced. {$result['blocked']} blocked, {$result['released']} released.");
        } catch (Throwable $e) {
            $calendars->recordFailure($feed, $e);

            return back()->with('error', 'Sync failed: '.$e->getMessage());
        }
    }

    /** How often we pull this one. */
    public function interval(Request $request, CalendarFeed $feed): JsonResponse|RedirectResponse
    {
        $this->authorize('manage', $feed->listing);

        $data = $request->validate([
            'sync_interval_minutes' => ['required', 'integer', 'in:15,30,60,180,360'],
        ]);

        $feed->forceFill($data)->save();

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return back()->with('status', 'Sync frequency updated.');
    }

    public function destroy(Request $request, CalendarFeed $feed): RedirectResponse
    {
        $this->authorize('manage', $feed->listing);

        // Removing the feed frees every night it was holding.
        $feed->nights()->delete();
        $feed->delete();

        return back()->with('status', 'Calendar removed and its blocked nights released.');
    }
}
