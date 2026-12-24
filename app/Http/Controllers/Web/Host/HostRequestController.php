<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\Deposits\DepositService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HostRequestController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly DepositService $deposits,
    ) {}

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
            // Guests in the house: the host checks them out.
            'staying' => $request->user()->hostedBookings()
                ->where('status', BookingStatus::CheckedIn)->whereNull('checked_out_at')
                ->with(['listing', 'customer', 'inspections'])
                ->orderBy('check_out_date')
                ->get(),
            'bookingService' => $this->bookings,
            // Stays that have started and still hold a deposit the host could claim against.
            'deposits' => $request->user()->hostedBookings()
                ->whereHas('escrowTransaction', fn ($q) => $q->whereIn('deposit_status', ['held', 'claimed']))
                ->where('check_in_date', '<=', now()->toDateString())
                ->with(['listing', 'customer', 'escrowTransaction'])
                ->orderByDesc('check_out_date')
                ->get(),
            'depositService' => $this->deposits,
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

        return back()->with('status', 'Booking confirmed. Funds are held in escrow until '.\App\Support\PayoutTiming::afterShort().'.');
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

    /** Check-out inspection form: the guest's code (from their QR) and the room checklist. */
    public function checkOutForm(Request $request, Booking $booking): View
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        return view('host.check-out', ['booking' => $booking->load(['listing', 'customer'])]);
    }

    public function checkOut(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'check' => ['array'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.config('stays.check_out_max_photos')],
            'photos.*' => ['image', 'max:10240'],
        ]);

        try {
            $this->bookings->hostCheckOut($booking, $request->user(), self::codeFrom($data['code'], 'URBANBNB-OUT'),
                array_map(fn ($v) => (bool) $v, $data['check'] ?? []), $data['notes'] ?? null, $request->file('photos', []));
        } catch (EscrowException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('host.requests')->with('status', 'Check-out recorded. The guest and our team have a copy.');
    }

    /** Accepts the bare code or the whole QR text ("URBANBNB-OUT|reference|code"). */
    public static function codeFrom(string $input, string $prefix): string
    {
        $parts = array_map('trim', explode('|', trim($input)));

        return strtoupper(count($parts) === 3 && strtoupper($parts[0]) === $prefix ? $parts[2] : end($parts));
    }

    /** The host reports damage against the deposit. An admin decides. */
    public function claimDeposit(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:20', 'max:1000'],
        ]);

        try {
            $this->deposits->claim($booking->loadMissing('escrowTransaction', 'listing'), $request->user(),
                (int) round($data['amount'] * 100), $data['reason']);
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Claim sent. The deposit is held while our team reviews it, and we will contact you both.');
    }
}
