<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Host\HostRequestController;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Check-in: the host shows a QR, the guest scans it (CustomerStayController).
 * Check-out: the guest shows a QR, the host scans it here and inspects the room.
 */
class CheckInController extends Controller
{
    /** The QR the host shows at arrival. Same code every time for a booking. */
    public function code(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $this->authorize('manageAsHost', $booking);
        $code = $bookings->issueCheckInCode($booking);

        return response()->json(['code' => $code, 'qr' => "URBANBNB-IN|{$booking->reference}|{$code}"])
            ->header('Cache-Control', 'no-store');
    }

    /** Multipart: code, check[key]=1|0, notes, photos[] (up to 5). */
    public function checkOut(Request $request, Booking $booking, BookingService $bookings): BookingResource
    {
        $this->authorize('manageAsHost', $booking);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'check' => ['array'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.config('stays.check_out_max_photos')],
            'photos.*' => ['image', 'max:10240'],
        ]);

        $booking = $bookings->hostCheckOut($booking, $request->user(), HostRequestController::codeFrom($data['code'], 'URBANBNB-OUT'),
            array_map(fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN), $data['check'] ?? []),
            $data['notes'] ?? null, $request->file('photos', []));

        return BookingResource::make($booking->load(['escrowTransaction', 'inspections.user']));
    }
}
