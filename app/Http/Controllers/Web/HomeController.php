<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\ListingCategory;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\Search\ListingSearch;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request, ListingSearch $search): View
    {
        $filters = $request->validate([
            'city' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string'],
            'guests'   => ['nullable', 'integer', 'min:1', 'max:50'],
            'adults'   => ['nullable', 'integer', 'min:0', 'max:30'],
            'children' => ['nullable', 'integer', 'min:0', 'max:30'],
            'infants'  => ['nullable', 'integer', 'min:0', 'max:10'],
            'pets'     => ['nullable', 'integer', 'min:0', 'max:10'],
            'q'        => ['nullable', 'string', 'max:120'],
            'lat'      => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng'      => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'bounds'   => ['nullable', 'string', 'max:80'],
            'check_in' => ['nullable', 'date_format:Y-m-d', 'required_with:check_out'],
            'check_out' => ['nullable', 'date_format:Y-m-d', 'after:check_in'],

            // Filter panel
            'price_min' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'price_max' => ['nullable', 'integer', 'min:0', 'max:1000000', 'gte:price_min'],
            'bedrooms' => ['nullable', 'integer', 'min:1', 'max:20'],
            'beds' => ['nullable', 'integer', 'min:1', 'max:30'],
            'bathrooms' => ['nullable', 'numeric', 'min:1', 'max:20'],
            'amenities' => ['nullable', 'array', 'max:20'],
            'amenities.*' => ['string', Rule::in(array_keys(config('listings.amenities')))],
            'instant_book' => ['nullable', 'boolean'],
            'rating_min' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'sort' => ['nullable', Rule::in(['recommended', 'price_low', 'price_high', 'rating', 'newest', 'distance'])],
        ]);

        $listings = Listing::query()
            ->approved()
            ->with(['photos', 'host.hostProfile'])
            ->when($filters['q'] ?? null, fn ($q, $v) => $search->text($q, $v))
            ->when(isset($filters['lat'], $filters['lng']), fn ($q) => $search->near(
                $q, (float) $filters['lat'], (float) $filters['lng'], (float) ($filters['radius_km'] ?? 50)))
            ->when(ListingSearch::parseBounds($filters['bounds'] ?? null), fn ($q, $b) => $search->within($q, ...$b))
            ->when($filters['city'] ?? null, fn ($q, $v) => $q->where('city', $v))
            ->when(ListingCategory::fromLegacy($filters['category'] ?? null), fn ($q, $c) => $q->where('category', $c->value))
            ->when(true, function ($q) use ($filters) {
                $total = max(1,
                    ($filters['adults']   ?? ($filters['guests'] ?? 1)) +
                    ($filters['children'] ?? 0)
                );
                $q->where('max_guests', '>=', $total);
            })
            ->when(($filters['pets'] ?? 0) > 0, fn ($q) => $q->where('pets_allowed', true))
            // Prices are stored in paise; the form speaks rupees.
            ->when($filters['price_min'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '>=', $v * 100))
            ->when($filters['price_max'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '<=', $v * 100))
            ->when($filters['bedrooms'] ?? null, fn ($q, $v) => $q->where('bedrooms', '>=', $v))
            ->when($filters['beds'] ?? null, fn ($q, $v) => $q->where('beds', '>=', $v))
            ->when($filters['bathrooms'] ?? null, fn ($q, $v) => $q->where('bathrooms', '>=', $v))
            ->when($filters['instant_book'] ?? null, fn ($q) => $q->where('instant_book', true))
            ->when($filters['rating_min'] ?? null, fn ($q, $v) => $q->where('rating_avg', '>=', $v)->where('rating_count', '>', 0))
            // Every chosen amenity must be present, not just one of them.
            ->when($filters['amenities'] ?? null, function ($q, $amenities) {
                foreach ($amenities as $amenity) {
                    $q->whereJsonContains('amenities', $amenity);
                }
            })
            ->when(
                ($filters['check_in'] ?? null) && ($filters['check_out'] ?? null),
                fn ($q) => $q->availableBetween($filters['check_in'], $filters['check_out'])
            )
            ->when(true, fn ($q) => match ($filters['sort'] ?? (isset($filters['lat'], $filters['lng']) ? 'distance' : 'recommended')) {
                'price_low' => $q->orderBy('nightly_price_minor'),
                'price_high' => $q->orderByDesc('nightly_price_minor'),
                'rating' => $q->orderByDesc('rating_count')->orderByDesc('rating_avg'),
                'newest' => $q->orderByDesc('approved_at'),
                'distance' => isset($filters['lat'], $filters['lng']) ? $q->orderBy('distance_km') : $q->orderByDesc('rating_count'),
                // Rated places first, then the rest by newest, so a new listing
                // with no reviews is not buried forever.
                default => $q->orderByDesc('rating_count')->orderByDesc('rating_avg')->orderByDesc('approved_at'),
            })
            ->paginate(12)
            ->withQueryString();

        return view('home', [
            'listings' => $listings,
            'cities' => Listing::query()->approved()->distinct()->orderBy('city')->pluck('city'),
            'categories' => ListingCategory::cases(),
            'filters' => $filters,
            'amenityOptions' => config('listings.amenities'),
            'priceBounds' => [
                'min' => (int) floor((Listing::query()->approved()->min('nightly_price_minor') ?? 0) / 100),
                'max' => (int) ceil((Listing::query()->approved()->max('nightly_price_minor') ?? 100000) / 100),
            ],
            // Real counts for the hero and section header. Nothing invented.
            'totalStays' => Listing::query()->approved()->count(),
            'totalCities' => Listing::query()->approved()->distinct()->count('city'),
            'saved' => auth()->check()
                ? auth()->user()->wishlists()->pluck('listing_id')->all()
                : [],
        ]);
    }
}
