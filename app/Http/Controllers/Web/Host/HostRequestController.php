<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HostRequestController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): View
    {
        return view('host.requests', [
            'requests' => $request->user()->hostedBookings()
                ->where('status', BookingStatus::Requested)
                ->with(['listing', 'customer', 'escrowTransaction'])
                ->orderBy('host_response_due_at')
                ->get(),
            'arrivals' => $request->user()->hostedBookings()
                ->where('status', BookingStatus::Confirmed)
                ->with(['listing', 'customer', 'escrowTransaction'])
                ->orderBy('check_in_date')
                ->get(),
        ]);
    }

    /** Approve = capture the guest's payment into escrow. The host is still not paid. */
    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        try {
            $this->bookings->approve($booking, $request->user());
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Booking confirmed. Funds are held in escrow until 24h after check-in.');
    }

    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        try {
            $this->bookings->decline($booking, $request->user(), $request->input('reason'));
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Request declined. The guest is not charged.');
    }

    /** Arrival check: starts the 24h dispute window before payout. */
    public function checkIn(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        $input = $request->validate(['code' => ['required', 'string', 'max:60']]);
        // The guest's screen shows "REFERENCE|CODE"; accept either form.
        $code = str_contains($input['code'], '|') ? explode('|', $input['code'])[1] : $input['code'];

        try {
            $this->bookings->checkIn($booking, $request->user(), trim($code));
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Guest checked in. Payout unlocks 24 hours from now.');
    }
}
