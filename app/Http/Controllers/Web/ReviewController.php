<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Reviews\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function create(Request $request, Booking $booking): View
    {
        abort_unless($this->reviews->canReview($booking, $request->user()), 403);

        return view('reviews.create', ['booking' => $booking->load('listing')]);
    }

    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'cleanliness' => ['nullable', 'integer', 'min:1', 'max:5'],
            'accuracy' => ['nullable', 'integer', 'min:1', 'max:5'],
            'check_in' => ['nullable', 'integer', 'min:1', 'max:5'],
            'communication' => ['nullable', 'integer', 'min:1', 'max:5'],
            'location' => ['nullable', 'integer', 'min:1', 'max:5'],
            'value' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:20', 'max:2000'],
            'private_feedback' => ['nullable', 'string', 'max:2000'],
        ], [
            'comment.min' => 'Please write a couple of sentences, so it is useful to the next guest.',
        ]);

        try {
            $this->reviews->create($booking, $request->user(), $data);
        } catch (EscrowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('trips')->with('status', 'Thank you. Your review is on the listing now.');
    }
}
