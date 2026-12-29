<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\GuestReview;
use App\Services\Reviews\GuestReviewService;
use App\Services\Reviews\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HostGuestReviewController extends Controller
{
    public function __construct(private readonly GuestReviewService $reviews) {}

    public function index(Request $request): View
    {
        $host = $request->user();

        return view('host.guest-reviews', [
            'pending' => $host->hostedBookings()
                ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::Completed])
                ->whereDate('check_out_date', '<', now()->toDateString())
                ->whereDate('check_out_date', '>=', now()->subDays(ReviewService::windowDays())->toDateString())
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('guest_reviews')->whereColumn('guest_reviews.booking_id', 'bookings.id'))
                ->with(['listing', 'customer'])
                ->orderByDesc('check_out_date')
                ->get(),
            'given' => GuestReview::query()->where('host_id', $host->id)->with(['guest', 'booking.listing'])->latest()->limit(50)->get(),
            'windowDays' => ReviewService::windowDays(),
        ]);
    }

    public function store(Request $request, Booking $booking): RedirectResponse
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
        ], [
            'comment.min' => 'Write a couple of sentences, so it is useful to the next host.',
        ]);

        try {
            $this->reviews->create($booking, $request->user(), $data);
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Thank you. Your review is saved and shows on the guest\'s profile.');
    }
}
