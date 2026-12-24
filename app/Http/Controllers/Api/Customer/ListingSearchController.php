<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Services\Escrow\PricingService;
use App\Services\Search\ListingSearch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ListingSearchController extends Controller
{
    /**
     * The filters both the list and the map understand. They mirror the
     * website's search bar and filter panel (HomeController), so a guest gets
     * the same results in the app as on urbanbnb.in, signed in or not.
     *
     * @return array<string, mixed>
     */
    private function filterRules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string'],
            'guests' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'adults' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'pets' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'check_in' => ['sometimes', 'date_format:Y-m-d', 'required_with:check_out'],
            'check_out' => ['sometimes', 'date_format:Y-m-d', 'after:check_in'],
            // Rupees, as on the website; max_price_minor (paise) is kept for older app builds.
            'price_min' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'price_max' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_price_minor' => ['sometimes', 'integer', 'min:0'],
            'bedrooms' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'beds' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'bathrooms' => ['sometimes', 'numeric', 'min:1', 'max:20'],
            'amenities' => ['sometimes', 'array', 'max:20'],
            'amenities.*' => ['string', Rule::in(array_keys(config('listings.amenities', [])))],
            'instant_book' => ['sometimes', 'boolean'],
            'rating_min' => ['sometimes', 'numeric', 'min:1', 'max:5'],
        ];
    }

    /** @param array<string, mixed> $f */
    private function applyFilters(Builder $query, array $f, ListingSearch $search): Builder
    {
        $people = isset($f['adults']) || isset($f['children'])
            ? ($f['adults'] ?? 0) + ($f['children'] ?? 0)
            : ($f['guests'] ?? 0);

        // amenities may arrive as amenities[]=wifi&amenities[]=parking or as "wifi,parking".
        return $query
            ->when($f['q'] ?? null, fn ($q, $v) => $search->text($q, $v))
            ->when($f['city'] ?? null, fn ($q, $v) => $q->where('city', $v))
            ->when(ListingCategory::fromLegacy($f['category'] ?? null), fn ($q, $c) => $q->where('category', $c->value))
            ->when($people > 0, fn ($q) => $q->where('max_guests', '>=', $people))
            ->when(($f['pets'] ?? 0) > 0, fn ($q) => $q->where('pets_allowed', true))
            ->when($f['price_min'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '>=', $v * 100))
            ->when($f['price_max'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '<=', $v * 100))
            ->when($f['max_price_minor'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '<=', $v))
            ->when($f['bedrooms'] ?? null, fn ($q, $v) => $q->where('bedrooms', '>=', $v))
            ->when($f['beds'] ?? null, fn ($q, $v) => $q->where('beds', '>=', $v))
            ->when($f['bathrooms'] ?? null, fn ($q, $v) => $q->where('bathrooms', '>=', $v))
            ->when($f['instant_book'] ?? false, fn ($q) => $q->where('instant_book', true))
            ->when($f['rating_min'] ?? null, fn ($q, $v) => $q->where('rating_avg', '>=', $v)->where('rating_count', '>', 0))
            ->when($f['amenities'] ?? null, function ($q, $amenities) {
                foreach ($amenities as $amenity) {
                    $q->whereJsonContains('amenities', $amenity);
                }
            })
            ->when(isset($f['check_in'], $f['check_out']), fn ($q) => $q->availableBetween($f['check_in'], $f['check_out']));
    }

    /** Accepts amenities as a list or a comma-separated string. */
    private function normaliseAmenities(Request $request): void
    {
        $a = $request->query('amenities');
        if (is_string($a)) {
            $request->merge(['amenities' => array_values(array_filter(array_map('trim', explode(',', $a))))]);
        }
    }

    public function index(Request $request, ListingSearch $search): AnonymousResourceCollection
    {
        $this->normaliseAmenities($request);
        $f = $request->validate([
            ...$this->filterRules(),
            'lat' => ['sometimes', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius_km' => ['sometimes', 'numeric', 'min:1', 'max:500'],
            'bounds' => ['sometimes', 'string', 'max:80'],
            'sort' => ['sometimes', 'in:recommended,distance,price_low,price_high,rating,newest'],
        ]);

        $near = isset($f['lat'], $f['lng']);

        $listings = Listing::query()
            ->approved()
            ->with(['photos', 'host.hostProfile'])
            ->when($near, fn ($q) => $search->near($q, (float) $f['lat'], (float) $f['lng'], (float) ($f['radius_km'] ?? 50)))
            ->when(ListingSearch::parseBounds($f['bounds'] ?? null), fn ($q, $b) => $search->within($q, ...$b))
            ->tap(fn ($q) => $this->applyFilters($q, $f, $search))
            ->when(true, fn ($q) => match ($f['sort'] ?? ($near ? 'distance' : 'recommended')) {
                'distance' => $near ? $q->orderBy('distance_km')->orderBy('id') : $q->orderByDesc('rating_avg')->orderBy('id'),
                'price_low' => $q->orderBy('nightly_price_minor')->orderBy('id'),
                'price_high' => $q->orderByDesc('nightly_price_minor')->orderBy('id'),
                'rating' => $q->orderByDesc('rating_avg')->orderBy('id'),
                'newest' => $q->orderByDesc('id'),
                default => $q->orderByDesc('rating_avg')->orderBy('id'),
            })
            ->cursorPaginate(20);

        return ListingResource::collection($listings);
    }

    /**
     * Pins for a map view: light rows, coarse coordinates (the same ~1 km
     * rounding the listing page uses before a booking), capped so one request
     * cannot pull the whole catalogue.
     */
    public function map(Request $request, ListingSearch $search): JsonResponse
    {
        $this->normaliseAmenities($request);
        $f = $request->validate([
            'bounds' => ['required', 'string', 'max:80'],
            ...$this->filterRules(),
        ]);

        $bounds = ListingSearch::parseBounds($f['bounds']);
        abort_if($bounds === null, 422, 'bounds must be south,west,north,east and cover a sensible area.');

        $pins = Listing::query()->approved()
            ->with('photos')
            ->tap(fn ($q) => $search->within($q, ...$bounds))
            ->tap(fn ($q) => $this->applyFilters($q, $f, $search))
            ->orderByDesc('rating_count')
            ->limit(200)
            ->get()
            ->map(fn (Listing $l) => [
                'id' => $l->public_id,
                'slug' => $l->slug,
                'title' => $l->title,
                'area' => $l->area,
                'lat' => $l->approximateCoordinates()[0],
                'lng' => $l->approximateCoordinates()[1],
                'nightly_price_minor' => $l->nightly_price_minor,
                'rating_avg' => (float) $l->rating_avg,
                'rating_count' => $l->rating_count,
                'photo' => $l->photos->first() ? \Illuminate\Support\Facades\Storage::disk('public')->url($l->photos->first()->path) : null,
            ]);

        return response()->json(['count' => $pins->count(), 'pins' => $pins->values()]);
    }

    public function show(Listing $listing): ListingResource
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);

        return ListingResource::make($listing->load(['photos', 'host.hostProfile', 'units']));
    }

    public function quote(Request $request, Listing $listing, PricingService $pricing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);
        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'unit_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $unit = isset($data['unit_id']) ? $listing->units()->active()->whereKey($data['unit_id'])->firstOrFail() : null;
        abort_if($unit === null && $listing->hasUnits(), 422, 'Choose a room to get a price.');

        $available = Listing::query()->whereKey($listing->id)
            ->availableBetween($data['check_in'], $data['check_out'])->exists();

        // For a room, the property being free is not enough; this room has to be.
        if ($available && $unit !== null) {
            $available = ! ListingNight::query()
                ->where('listing_id', $listing->id)
                ->whereIn('unit_id', [0, $unit->id])
                ->where('night', '>=', $data['check_in'])
                ->where('night', '<', $data['check_out'])->exists();
        }

        return response()->json([
            'available' => $available,
            'unit_id' => $unit?->id,
            ...$pricing->quote($listing, CarbonImmutable::parse($data['check_in']), CarbonImmutable::parse($data['check_out']), (int) ($data['guests'] ?? 1), $unit)->toGuestArray(),
        ]);
    }
}
