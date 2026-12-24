<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreListingWebRequest;
use App\Models\Listing;
use App\Models\ListingPhoto;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Support\Settings;
use Illuminate\Support\Str;

class HostListingController extends Controller
{
    public function index(Request $request): View
    {
        return view('host.listings', [
            'listings' => $request->user()->listings()->with('photos')->latest()->get(),
            'minPhotos' => Settings::get('min_listing_photos'),
        ]);
    }

    public function create(): View
    {
        return view('host.listing-form', $this->formData(new Listing));
    }

    public function store(StoreListingWebRequest $request): RedirectResponse
    {
        $listing = new Listing($request->listingData());
        $listing->slug = Str::slug($listing->title).'-'.Str::lower(Str::random(6));
        $listing->host_id = $request->user()->id;
        $listing->status = ListingStatus::Draft;
        $listing->country_code ??= 'IN';
        $listing->timezone ??= 'Asia/Kolkata';
        $listing->save();

        return redirect()->route('host.listings.edit', $listing)
            ->with('status', 'Draft saved. Add photos, then send it for review.');
    }

    public function edit(Request $request, Listing $listing): View
    {
        $this->authorize('manage', $listing);

        return view('host.listing-form', $this->formData($listing->load('photos')));
    }

    public function update(StoreListingWebRequest $request, Listing $listing): RedirectResponse
    {
        $this->authorize('update', $listing);
        $listing->update($request->listingData());

        return back()->with('status', 'Changes saved.');
    }

    /** Private arrival notes: editable on live places too, unlike the reviewed public details. */
    public function updateGuidebook(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);
        $listing->update($request->validate(['guidebook' => ['nullable', 'string', 'max:3000']]));

        return back()->with('status', 'Guidebook saved.');
    }

    public function uploadPhoto(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);

        $data = $request->validate([
            'photos' => ['required', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], ['photos' => 'photos']);

        $position = (int) $listing->photos()->max('position');

        foreach ($data['photos'] as $photo) {
            $listing->photos()->create([
                'path' => $photo->store("listings/{$listing->public_id}", 'public'),
                'position' => ++$position,
            ]);
        }

        $count = count($data['photos']);

        return back()->with('status', "{$count} ".Str::plural('photo', $count).' added.');
    }

    public function destroyPhoto(Request $request, Listing $listing, ListingPhoto $photo): RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($photo->listing_id === $listing->id, 404);

        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        return back()->with('status', 'Photo removed.');
    }

    /** Hands the listing to the admin moderation queue. */
    public function submit(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('update', $listing);

        $missing = $this->missingRequirements($listing, $request);

        if ($missing !== []) {
            return back()->with('error', 'Before sending for review: '.implode(' ', $missing));
        }

        $listing->forceFill([
            'status' => ListingStatus::PendingApproval,
            'submitted_at' => now(),
            'rejection_reason' => null,
        ])->save();

        return redirect()->route('host.listings')
            ->with('status', 'Sent for review. Our team checks new places within a day, and you will see the result here.');
    }

    /** @return list<string> plain-language list of what still blocks submission */
    private function missingRequirements(Listing $listing, Request $request): array
    {
        $min = Settings::get('min_listing_photos');
        $photos = $listing->photos()->count();
        $missing = [];

        if ($photos < $min) {
            $missing[] = 'add '.($min - $photos).' more '.Str::plural('photo', $min - $photos).';';
        }
        if (! $request->user()->hostProfile?->canReceivePayouts()) {
            $missing[] = 'add and verify your payout account;';
        }

        return $missing;
    }

    private function formData(Listing $listing): array
    {
        return [
            'listing' => $listing,
            'categories' => ListingCategory::cases(),
            'amenities' => config('listings.amenities'),
            'minPhotos' => Settings::get('min_listing_photos'),
            'payoutReady' => (bool) auth()->user()->hostProfile?->canReceivePayouts(),
        ];
    }
}
