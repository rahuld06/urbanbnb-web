<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Wishlist;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        return view('wishlist.index', [
            'listings' => Listing::query()
                ->whereIn('id', $request->user()->wishlists()->select('listing_id'))
                ->with('photos')
                ->get(),
        ]);
    }

    /** Toggles, so one button serves both states. Answers JSON to the heart on a card. */
    public function toggle(Request $request, Listing $listing): JsonResponse|RedirectResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);

        $existing = Wishlist::query()
            ->where('user_id', $request->user()->id)
            ->where('listing_id', $listing->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $saved = false;
        } else {
            Wishlist::query()->create([
                'user_id' => $request->user()->id,
                'listing_id' => $listing->id,
            ]);
            $saved = true;
        }

        if ($request->expectsJson()) {
            return response()->json(['saved' => $saved]);
        }

        return back()->with('status', $saved ? 'Saved to your list.' : 'Removed from your list.');
    }
}
