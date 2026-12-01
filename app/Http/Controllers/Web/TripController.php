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
    /** Check-in: the code from the host's QR, and the guest's room checklist. */
    public function checkInForm(Request $request, Booking $booking): View
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        return view('trips.check-in', ['booking' => $booking->load('listing')]);
    }

    public function checkIn(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'check' => ['array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->bookings->guestCheckIn($booking, $request->user(),
                \App\Http\Controllers\Web\Host\HostRequestController::codeFrom($data['code'], 'URBANBNB-IN'),
                array_map(fn ($v) => (bool) $v, $data['check'] ?? []), $data['notes'] ?? null);
        } catch (EscrowException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('trips')->with('status', 'You are checked in. Enjoy your stay!');
    }
}
