<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\Calendar\CalendarService;
use Illuminate\Http\Response;

class CalendarController extends Controller
{
    /**
     * The listing's calendar, for Airbnb and others to subscribe to.
     *
     * Authenticated by an unguessable token in the URL rather than a login,
     * because the platforms fetching it cannot sign in. It therefore exposes
     * only which nights are taken: no guest names, no prices, no references.
     */
    public function __invoke(string $token, CalendarService $calendars): Response
    {
        $listing = Listing::query()->where('ical_token', $token)->firstOrFail();

        return response($calendars->export($listing), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="urbanbnb-'.$listing->public_id.'.ics"',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }
}
