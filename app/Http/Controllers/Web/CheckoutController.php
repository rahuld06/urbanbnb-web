<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Listing;
use App\Services\BookingService;
use App\Services\Payments\PaymentManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    /** Holds the dates and opens a manual-capture order, then shows the payment page. */
    public function store(Request $request, Listing $listing): RedirectResponse
    {
        /*
        | Booking is where an unconfirmed address actually costs something: the
        | check-in code, the invoice and any refund notice all go to it. Browsing
        | stays open; this one step does not.
        */
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('warning', 'Confirm your email before booking. Your check-in code and '
                    .'invoice are sent there, so a wrong address means you never receive them.');
        }

        if (! $request->user()->hasSubmittedKyc()) {
            session()->put('kyc.return', url()->previous());

            return redirect()->route('kyc')->with('warning', 'Add your ID once before your first booking. It takes a minute.');
        }

        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1', 'max:50'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $result = $this->bookings->createRequest(
                customer: $request->user(),
                listing: $listing,
                checkIn: CarbonImmutable::parse($data['check_in']),
                checkOut: CarbonImmutable::parse($data['check_out']),
                guests: (int) $data['guests'],
                unitId: ! empty($data['unit_id']) ? (int) $data['unit_id'] : null,
            );
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'We could not start the payment just now. Please try again in a minute.');
        }

        // The checkout payload is short-lived; keep it out of the database.
        session()->put("checkout.{$result['booking']->reference}", $result['checkout']);

        return redirect()->route('checkout.show', $result['booking']);
    }

    public function show(Request $request, Booking $booking): View|RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        if ($booking->status !== BookingStatus::PendingPayment) {
            return redirect()->route('trips')->with('status', 'This booking is already paid.');
        }

        $checkout = session("checkout.{$booking->reference}");
        if (! $checkout) {
            try {
                $checkout = $this->bookings->resumeCheckout($booking);
            } catch (EscrowException $e) {
                return redirect()->route('trips')->with('error', $e->getMessage());
            }
        }

        return view('checkout.pay', [
            'booking' => $booking->load('listing'),
            'checkout' => $checkout,
        ]);
    }

    /** Razorpay posts back here; the signature and amount are verified server-side. */
    public function verify(Request $request, Booking $booking, PaymentManager $payments): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        $payload = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:40'],
            'razorpay_order_id' => ['required', 'string', 'max:40'],
            'razorpay_signature' => ['required', 'string', 'size:64'],
        ]);

        $escrow = $booking->escrowTransaction()->firstOrFail();

        try {
            $auth = $payments->gateway($escrow->gateway)->confirmFromClient($escrow, $payload);
            if ($auth !== null) {
                $this->bookings->handleAuthorized($escrow, $auth);
            }
        } catch (EscrowException $e) {
            return redirect()->route('trips')->with('error', $e->getMessage());
        }

        session()->forget("checkout.{$booking->reference}");

        return redirect()->route('checkout.done', $booking->refresh());
    }

    /** A proper confirmation page, rather than dropping people on a list. */
    public function done(Request $request, Booking $booking): View
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        return view('checkout.done', [
            'booking' => $booking->load(['listing', 'escrowTransaction', 'invoices']),
        ]);
    }
}
