<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreListingRequest;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ListingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ListingResource::collection(
            $request->user()->listings()->with('photos')->latest()->paginate(20)
        );
    }

    public function store(StoreListingRequest $request): JsonResponse
    {
        $listing = new Listing($request->validated());
        $listing->slug = Str::slug($listing->title).'-'.Str::lower(Str::random(6));
        $listing->host_id = $request->user()->id;
        $listing->status = ListingStatus::Draft;
        $listing->save();

        return ListingResource::make($listing)->response()->setStatusCode(201);
    }

    public function show(Listing $listing): ListingResource
    {
        $this->authorize('manage', $listing);

        return ListingResource::make($listing->load('photos'));
    }

    public function update(StoreListingRequest $request, Listing $listing): ListingResource
    {
        $this->authorize('update', $listing);
        $listing->update($request->validated());

        return ListingResource::make($listing);
    }

    /** Sends the listing to the admin moderation queue. */
    public function submit(Listing $listing): ListingResource
    {
        $this->authorize('update', $listing);
        $min = \App\Support\Settings::get('min_listing_photos');
        abort_if($listing->photos()->count() < $min, 422, "Add at least {$min} photos before submitting.");

        $listing->forceFill([
            'status' => ListingStatus::PendingApproval,
            'submitted_at' => now(),
            'rejection_reason' => null,
        ])->save();

        return ListingResource::make($listing);
    }

    public function uploadPhoto(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=1024'],
            'caption' => ['nullable', 'string', 'max:160', new \App\Rules\NoContactDetails],
        ]);

        $photo = $listing->photos()->create([
            'path' => $data['photo']->store("listings/{$listing->public_id}", 'public'),
            'caption' => $data['caption'] ?? null,
            'position' => (int) $listing->photos()->max('position') + 1,
        ]);

        return response()->json(['id' => $photo->id], 201);
    }

    public function destroy(Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        abort_if(
            $listing->bookings()->whereIn('status', ['pending_payment', 'requested', 'confirmed', 'checked_in'])->exists(),
            409,
            'This listing has active bookings.'
        );
        $listing->forceFill(['status' => ListingStatus::Archived])->save();
        $listing->delete();

        return response()->json(status: 204);
    }
}
