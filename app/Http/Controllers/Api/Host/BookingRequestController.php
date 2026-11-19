<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** "Pending Booking Approvals" panel on the host dashboard. */
class BookingRequestController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BookingResource::collection(
            $request->user()->hostedBookings()
                ->where('status', BookingStatus::Requested)
                ->with(['listing', 'customer', 'escrowTransaction'])
                ->orderBy('host_response_due_at')
                ->paginate(20)
        );
    }

    public function approve(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('manageAsHost', $booking);

        return BookingResource::make(
            $this->bookings->approve($booking, $request->user())->load('escrowTransaction')
        );
    }

    public function decline(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('manageAsHost', $booking);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return BookingResource::make($this->bookings->decline($booking, $request->user(), $reason));
    }
}
