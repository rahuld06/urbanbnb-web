<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Services\Escrow\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListingSearchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'city' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string'],
            'guests' => ['sometimes', 'integer', 'min:1'],
            'max_price_minor' => ['sometimes', 'integer', 'min:0'],
            'check_in' => ['sometimes', 'date_format:Y-m-d', 'required_with:check_out'],
            'check_out' => ['sometimes', 'date_format:Y-m-d', 'after:check_in'],
            'instant_book' => ['sometimes', 'boolean'],
        ]);

        $listings = Listing::query()
            ->approved()
            ->with(['photos', 'host.hostProfile'])
            ->when($f['city'] ?? null, fn ($q, $v) => $q->where('city', $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['guests'] ?? null, fn ($q, $v) => $q->where('max_guests', '>=', $v))
            ->when($f['max_price_minor'] ?? null, fn ($q, $v) => $q->where('nightly_price_minor', '<=', $v))
            ->when($request->boolean('instant_book'), fn ($q) => $q->where('instant_book', true))
            ->when(isset($f['check_in']), fn ($q) => $q->availableBetween($f['check_in'], $f['check_out']))
            ->orderByDesc('rating_avg')
            ->cursorPaginate(20);

        return ListingResource::collection($listings);
    }

    public function show(Listing $listing): ListingResource
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);

        return ListingResource::make($listing->load(['photos', 'host.hostProfile']));
    }

    public function quote(Request $request, Listing $listing, PricingService $pricing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);
        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ]);

        $available = Listing::query()->whereKey($listing->id)
            ->availableBetween($data['check_in'], $data['check_out'])->exists();

        return response()->json([
            'available' => $available,
            ...$pricing->quote($listing, CarbonImmutable::parse($data['check_in']), CarbonImmutable::parse($data['check_out']))->toGuestArray(),
        ]);
    }
}
