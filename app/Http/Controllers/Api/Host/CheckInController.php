<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\Request;

class CheckInController extends Controller
{
    /** Host scans the guest's QR code; the 24h payout clock starts now. */
    public function store(Request $request, Booking $booking, BookingService $bookings): BookingResource
    {
        $this->authorize('manageAsHost', $booking);
        $code = $request->validate(['code' => ['required', 'string', 'size:10']])['code'];

        return BookingResource::make($bookings->checkIn($booking, $request->user(), $code)->load('escrowTransaction'));
    }
}
