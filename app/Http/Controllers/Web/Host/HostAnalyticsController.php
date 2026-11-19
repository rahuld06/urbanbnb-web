<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\Review;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Host analytics.
 *
 * The hotel measures the spec asks for, defined the way the industry defines
 * them, so a host comparing against another platform sees the same thing:
 *
 *   ADR     revenue divided by nights actually sold
 *   RevPAR  revenue divided by nights available, sold or not
 *
 * RevPAR is the honest one: a high ADR on three nights a month is a worse
 * business than a modest ADR on twenty.
 */
class HostAnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $host = $request->user();
        $since = CarbonImmutable::today()->subMonths(11)->startOfMonth();

        $listings = Listing::query()->where('host_id', $host->id)->get();
        $listingIds = $listings->pluck('id');

        $earning = [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed];

        // The escrow row carries the payout, and every revenue figure below
        // reads it, so it is loaded once rather than per booking.
        $bookings = Booking::query()
            ->where('host_id', $host->id)
            ->where('check_in_date', '>=', $since)
            ->with('escrowTransaction:id,booking_id,host_payout_minor')
            ->get();

        $earned = $bookings->whereIn('status', $earning);

        // Nights sold, counted from the nights table rather than estimated
        $nightsSold = ListingNight::query()
            ->whereIn('listing_id', $listingIds)
            ->where('source', 'booking')
            ->where('night', '>=', $since)
            ->where('night', '<', CarbonImmutable::today())
            ->count();

        // Nights available: every listing, every day it has been live
        $nightsAvailable = $listings->sum(function (Listing $listing) use ($since) {
            $from = max($since->timestamp, ($listing->approved_at ?? $listing->created_at)->timestamp);

            return max(0, CarbonImmutable::createFromTimestamp($from)->diffInDays(CarbonImmutable::today()));
        });

        $revenueMinor = (int) $earned->sum(fn (Booking $booking) => $booking->escrowTransaction?->host_payout_minor ?? 0);

        $byMonth = $earned
            ->groupBy(fn (Booking $booking) => $booking->check_in_date->format('Y-m'))
            ->map(fn ($group) => (int) $group->sum(fn (Booking $b) => $b->escrowTransaction?->host_payout_minor ?? 0));

        $months = collect(range(11, 0))->map(function (int $i) use ($byMonth) {
            $month = CarbonImmutable::today()->subMonths($i);

            return [
                'label' => $month->format('M'),
                'full' => $month->format('F Y'),
                'minor' => $byMonth[$month->format('Y-m')] ?? 0,
            ];
        });

        $cancelled = $bookings->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Declined])->count();

        return view('host.analytics', [
            'revenueMinor' => $revenueMinor,
            'bookingCount' => $earned->count(),
            'nightsSold' => $nightsSold,
            'nightsAvailable' => $nightsAvailable,
            'occupancy' => $nightsAvailable > 0 ? round($nightsSold / $nightsAvailable * 100, 1) : 0.0,
            'adrMinor' => $nightsSold > 0 ? (int) round($revenueMinor / $nightsSold) : 0,
            'revparMinor' => $nightsAvailable > 0 ? (int) round($revenueMinor / $nightsAvailable) : 0,
            'cancellationRate' => $bookings->count() > 0 ? round($cancelled / $bookings->count() * 100, 1) : 0.0,
            'rating' => Review::query()->where('host_id', $host->id)->where('is_published', true)->avg('rating'),
            'reviewCount' => Review::query()->where('host_id', $host->id)->where('is_published', true)->count(),
            'months' => $months,
            'byListing' => $listings->map(fn (Listing $listing) => [
                'title' => $listing->title,
                'minor' => (int) $earned->where('listing_id', $listing->id)
                    ->sum(fn (Booking $b) => $b->escrowTransaction?->host_payout_minor ?? 0),
                'bookings' => $earned->where('listing_id', $listing->id)->count(),
            ])->sortByDesc('minor')->values(),
            'responseRate' => $this->responseRate($host->id),
        ]);
    }

    /** Share of booking requests answered before they expired. */
    private function responseRate(int $hostId): ?float
    {
        $decided = Booking::query()
            ->where('host_id', $hostId)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn,
                BookingStatus::Completed, BookingStatus::Declined, BookingStatus::Expired])
            ->selectRaw("SUM(CASE WHEN status = 'expired' THEN 0 ELSE 1 END) AS answered, COUNT(*) AS total")
            ->first();

        return $decided?->total > 0 ? round($decided->answered / $decided->total * 100, 1) : null;
    }
}
