<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Host\HostRequestController;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\Kyc\GuestKyc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The guest's ID, check-in (scanning the host's QR) and check-out QR, for the app. */
class StayController extends Controller
{
    public function kyc(Request $request): JsonResponse
    {
        return response()->json(GuestKyc::present($request->user()));
    }

    /** Multipart: type, document, email?, phone?, whatsapp? */
    public function submitKyc(Request $request, GuestKyc $kyc): JsonResponse
    {
        $data = $request->validate(GuestKyc::rules($request->user()), GuestKyc::messages());
        $kyc->submit($request->user(), $data, $request->file('document'));

        return response()->json(GuestKyc::present($request->user()->refresh()), 201);
    }

    /** The checklist the app shows at check-in and check-out. */
    public function checklists(): JsonResponse
    {
        $list = fn (array $items) => collect($items)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values();

        return response()->json(['check_in' => $list(config('stays.check_in')), 'check_out' => $list(config('stays.check_out')),
            'check_out_max_photos' => (int) config('stays.check_out_max_photos')]);
    }

    /** JSON: code (or the whole QR text), check{key: bool}, notes. */
    public function checkIn(Request $request, Booking $booking, BookingService $bookings): BookingResource
    {
        $this->authorize('viewAsCustomer', $booking);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'check' => ['array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $booking = $bookings->guestCheckIn($booking, $request->user(), HostRequestController::codeFrom($data['code'], 'URBANBNB-IN'),
            array_map(fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN), $data['check'] ?? []), $data['notes'] ?? null);

        return BookingResource::make($booking->load(['escrowTransaction', 'inspections.user']));
    }

    /** The QR the guest shows when leaving. */
    public function checkOutCode(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $this->authorize('viewAsCustomer', $booking);
        abort_unless($booking->status->value === 'checked_in', 409, 'The check-out QR is available once you have checked in.');
        $code = $bookings->checkOutCode($booking);

        return response()->json(['code' => $code, 'qr' => "URBANBNB-OUT|{$booking->reference}|{$code}"]);
    }
}
