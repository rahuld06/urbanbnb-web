<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MessageThread;
use App\Services\Messaging\MessagingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function __construct(private readonly MessagingService $messaging) {}

    public function index(Request $request): View
    {
        return view('messages.index', [
            'threads' => MessageThread::query()
                ->for($request->user())
                ->with(['listing', 'booking', 'guest', 'host'])
                ->whereNotNull('last_message_at')
                ->orderByDesc('last_message_at')
                ->get(),
        ]);
    }

    public function show(Request $request, MessageThread $thread): View
    {
        abort_unless($thread->isParticipant($request->user()), 403);

        $this->messaging->markRead($thread, $request->user());

        return view('messages.show', [
            'thread' => $thread->load(['messages.sender', 'listing', 'booking']),
            'other' => $thread->counterpart($request->user()),
            'isHost' => $request->user()->id === $thread->host_id,
        ]);
    }

    /** Opens the thread for a booking, creating it if this is the first message. */
    public function start(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless(
            in_array($request->user()->id, [$booking->customer_id, $booking->host_id], true),
            403,
        );

        return redirect()->route('messages.show', $this->messaging->threadFor($booking));
    }

    public function store(Request $request, MessageThread $thread): JsonResponse|RedirectResponse
    {
        abort_unless($thread->isParticipant($request->user()), 403);
        abort_if($thread->is_closed, 403, 'This conversation is closed.');

        $data = $request->validate(\App\Services\Messaging\MessageMedia::rules(), \App\Services\Messaging\MessageMedia::messages());
        $media = \App\Services\Messaging\MessageMedia::store($thread, $request);

        $result = $this->messaging->send($thread, $request->user(), (string) ($data['body'] ?? ''), $media);

        if ($request->expectsJson()) {
            return response()->json([
                'warning' => $result['warning'],
                'sent_at' => $result['message']->created_at->format('j M, g:ia'),
            ]);
        }

        return back()->with($result['warning'] ? 'warning' : 'status',
            $result['warning'] ?? 'Sent.');
    }
}
