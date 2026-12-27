<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Rooms inside one property, for a homestay that rents them separately. */
class HostUnitController extends Controller
{
    public function store(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_if($listing->units()->count() >= 30, 422, 'A property can have at most 30 rooms.');

        $listing->units()->create($this->data($request) + ['position' => $listing->units()->count()]);

        return back()->with('status', 'Room added. Guests now choose a room when they book this place.');
    }

    public function update(Request $request, Listing $listing, ListingUnit $unit): RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($unit->listing_id === $listing->id, 404);

        $unit->update($this->data($request));

        return back()->with('status', 'Room saved.');
    }

    public function destroy(Request $request, Listing $listing, ListingUnit $unit): RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($unit->listing_id === $listing->id, 404);

        // A room with stays on the books is switched off, not deleted, so those bookings keep their history.
        $hasBookings = \App\Models\Booking::query()->where('unit_id', $unit->id)->exists();

        if ($hasBookings) {
            $unit->update(['is_active' => false]);

            return back()->with('status', 'Room hidden. Existing bookings are not affected.');
        }

        $unit->delete();

        return back()->with('status', 'Room removed.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\NoContactDetails],
            'description' => ['nullable', 'string', 'max:500', new \App\Rules\NoContactDetails],
            'max_guests' => ['required', 'integer', 'min:1', 'max:20'],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:10'],
            'beds' => ['required', 'integer', 'min:1', 'max:20'],
            'price' => ['nullable', 'numeric', 'min:100', 'max:1000000'],
        ]);

        return [
            'name' => $d['name'],
            'description' => $d['description'] ?? null,
            'max_guests' => $d['max_guests'],
            'bedrooms' => $d['bedrooms'],
            'beds' => $d['beds'],
            'nightly_price_minor' => isset($d['price']) && $d['price'] !== '' ? (int) round($d['price'] * 100) : null,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
