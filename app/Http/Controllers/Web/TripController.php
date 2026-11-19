<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TripController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): View
    {
        return view('trips.index', [
            'trips' => $request->user()->bookings()
                ->with(['listing', 'escrowTransaction', 'invoices', 'review'])
                ->latest()
                ->paginate(10),
        ]);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        try {
            $booking = $this->bookings->cancelByCustomer($booking, $request->user(), $request->input('reason'));
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        $back = $booking->cancellation_refund_minor;

        return back()->with('status', $back !== null && $back < ($booking->total_price_minor)
            ? 'Booking cancelled. ₹'.number_format($back / 100, 2).' is on its way back to you.'
            : 'Booking cancelled. Your refund is on its way.');
    }

    /** One-time code the host scans (or types) at arrival. */
    public function checkInCode(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        try {
            $code = $this->bookings->issueCheckInCode($booking);
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('checkin_code', $booking->reference.'|'.$code);
    }
}
