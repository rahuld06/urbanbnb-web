<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Escrow\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    /** The host, and guests whose stay is confirmed, see the front door. Nobody else. */
    private function maySeeExactLocation(Request $request, Listing $listing): bool
    {
        $user = $request->user();

        if ($user === null) {
            return false;
        }
        if ($user->id === $listing->host_id) {
            return true;
        }

        return Booking::query()
            ->where('customer_id', $user->id)
            ->where('listing_id', $listing->id)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed])
            ->exists();
    }

    public function show(Request $request, Listing $listing, PricingService $pricing): View
    {
        // Admins and the owner can preview a listing before it is published.
        $user = $request->user();
        $isPreview = $listing->status !== ListingStatus::Approved;

        abort_if($isPreview && ! ($user?->isAdmin() || $user?->id === $listing->host_id), 404);

        $dates = $request->validate([
            'check_in' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['nullable', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'min:1'],
        ]);

        $quote = null;
        $available = null;

        if (($dates['check_in'] ?? null) && ($dates['check_out'] ?? null)) {
            $quote = $pricing->quote(
                $listing,
                CarbonImmutable::parse($dates['check_in']),
                CarbonImmutable::parse($dates['check_out']),
            );
            $available = Listing::query()->whereKey($listing->id)
                ->availableBetween($dates['check_in'], $dates['check_out'])->exists();
        }

        return view('listings.show', [
            'listing' => $listing->load(['photos', 'host.hostProfile']),
            'showExactLocation' => $this->maySeeExactLocation($request, $listing),
            'isPreview' => $isPreview,
            'saved' => auth()->check()
                ? auth()->user()->wishlists()->pluck('listing_id')->all()
                : [],
            'quote' => $quote,
            'available' => $available,
            'dates' => $dates,
        ]);
    }
}
