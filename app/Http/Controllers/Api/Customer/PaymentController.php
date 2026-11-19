<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Called by the app right after Razorpay Checkout succeeds. Verifies the
 * signature and the payment server-side, so the booking moves to "requested"
 * immediately instead of waiting for the webhook (which remains the backup).
 */
class PaymentController extends Controller
{
    public function verify(Request $request, Booking $booking, PaymentManager $payments, BookingService $bookings): JsonResponse
    {
        $this->authorize('viewAsCustomer', $booking);

        $payload = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:40'],
            'razorpay_order_id' => ['required', 'string', 'max:40'],
            'razorpay_signature' => ['required', 'string', 'size:64'],
        ]);

        $escrow = $booking->escrowTransaction()->firstOrFail();
        $auth = $payments->gateway($escrow->gateway)->confirmFromClient($escrow, $payload);

        if ($auth !== null) {
            $booking = $bookings->handleAuthorized($escrow, $auth);
        }

        return response()->json([
            'booking' => BookingResource::make($booking->load('escrowTransaction')),
        ]);
    }
}
