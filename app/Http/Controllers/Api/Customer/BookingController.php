<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Listing;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BookingResource::collection(
            $request->user()->bookings()
                ->with(['listing.photos', 'listing.host.hostProfile', 'escrowTransaction', 'review'])
                ->latest()
                ->paginate(20)
        );
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('viewAsCustomer', $booking);

        return BookingResource::make($booking->load(['listing.photos', 'listing.host.hostProfile', 'escrowTransaction', 'review', 'inspections.user']));
    }

    /** Returns the provider-specific checkout payload (Razorpay order by default). */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $listing = Listing::query()->where('public_id', $request->validated('listing_id'))->firstOrFail();

        $result = $this->bookings->createRequest(
            customer: $request->user(),
            listing: $listing,
            checkIn: CarbonImmutable::parse($request->validated('check_in')),
            checkOut: CarbonImmutable::parse($request->validated('check_out')),
            guests: (int) $request->validated('guests'),
            unitId: $request->validated('unit_id') ? (int) $request->validated('unit_id') : null,
        );

        return response()->json([
            'booking' => BookingResource::make($result['booking']),
            'payment' => $result['checkout'],
        ], 201);
    }

    /** Reopens checkout for an unpaid booking (same order, same held dates). */
    public function resumePayment(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('viewAsCustomer', $booking);

        return response()->json([
            'booking' => BookingResource::make($booking),
            'payment' => $this->bookings->resumeCheckout($booking),
        ]);
    }

    public function cancel(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('viewAsCustomer', $booking);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return BookingResource::make($this->bookings->cancelByCustomer($booking, $request->user(), $reason));
    }


}
