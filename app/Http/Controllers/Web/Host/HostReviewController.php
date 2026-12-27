<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\Reviews\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HostReviewController extends Controller
{
    public function index(Request $request): View
    {
        return view('host.reviews', [
            'reviews' => Review::query()
                ->where('host_id', $request->user()->id)
                ->where('is_published', true)
                ->with(['listing', 'author', 'booking'])
                ->latest()
                ->get(),
        ]);
    }

    public function reply(Request $request, Review $review, ReviewService $reviews): RedirectResponse
    {
        $data = $request->validate([
            'host_reply' => ['required', 'string', 'min:10', 'max:1500', new \App\Rules\NoContactDetails],
        ]);

        $reviews->reply($review, $request->user(), $data['host_reply']);

        return back()->with('status', 'Your reply is on the listing.');
    }
}
