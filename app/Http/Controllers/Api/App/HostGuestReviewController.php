<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Deposits\DepositService;
use App\Services\Reviews\GuestReviewService;
use App\Services\Reviews\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Host side of the Flutter app: review a guest, and report damage against a deposit. */
class HostGuestReviewController extends Controller
{
    public function __construct(
        private readonly GuestReviewService $reviews,
        private readonly DepositService $deposits,
    ) {}

    public function pending(Request $request): JsonResponse
    {
        $bookings = $request->user()->hostedBookings()
            ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::Completed])
            ->whereDate('check_out_date', '<', now()->toDateString())
            ->whereDate('check_out_date', '>=', now()->subDays(ReviewService::windowDays())->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('guest_reviews')->whereColumn('guest_reviews.booking_id', 'bookings.id'))
            ->with(['listing', 'customer'])
            ->orderByDesc('check_out_date')
            ->get();

        return response()->json(['data' => $bookings->map(fn (Booking $b) => [
            'booking' => $b->reference,
            'guest_name' => $b->customer->name,
            'listing' => $b->listing->title,
            'check_out' => $b->check_out_date->toDateString(),
            'review_closes' => $b->check_out_date->copy()->addDays(ReviewService::windowDays())->toDateString(),
        ])->values()]);
    }

    public function store(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'cleanliness' => ['nullable', 'integer', 'min:1', 'max:5'],
            'communication' => ['nullable', 'integer', 'min:1', 'max:5'],
            'house_rules' => ['nullable', 'integer', 'min:1', 'max:5'],
            'would_host_again' => ['nullable', 'boolean'],
            'comment' => ['required', 'string', 'min:20', 'max:1500'],
            'private_feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $review = $this->reviews->create($booking, $request->user(), $data);
        } catch (EscrowException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->status);
        }

        return response()->json(['id' => $review->id, 'rating' => $review->rating], 201);
    }

    public function claimDeposit(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($booking->host_id === $request->user()->id, 403);

        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:100', 'max:100000000'],
            'reason' => ['required', 'string', 'min:20', 'max:1000'],
        ]);

        try {
            $e = $this->deposits->claim($booking->loadMissing('escrowTransaction', 'listing', 'customer'), $request->user(),
                (int) $data['amount_minor'], $data['reason']);
        } catch (EscrowException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->status);
        }

        return response()->json(['deposit_status' => $e->deposit_status, 'claim_minor' => $e->deposit_claim_minor], 201);
    }
}
