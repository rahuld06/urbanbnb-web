<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\MessageThread;
use App\Services\Messaging\MessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Guest ↔ host conversations, one per booking. Used by both apps. */
class MessageController extends Controller
{
    public function __construct(private readonly MessagingService $messaging) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $request->query('as'); // 'guest' | 'host' | null (both)

        $threads = MessageThread::query()
            ->for($user)
            ->when($role === 'guest', fn ($q) => $q->where('guest_id', $user->id))
            ->when($role === 'host', fn ($q) => $q->where('host_id', $user->id))
            ->with(['listing.photos', 'booking', 'guest', 'host', 'messages' => fn ($q) => $q->latest()->limit(1)])
            ->whereNotNull('last_message_at')
            ->orderByDesc('last_message_at')
            ->get();

        return response()->json([
            'data' => $threads->map(fn (MessageThread $t) => $this->presentThread($t, $user))->values(),
            'unread_total' => $this->messaging->unreadCount($user),
        ]);
    }

    public function show(Request $request, MessageThread $thread): JsonResponse
    {
        $user = $request->user();
        abort_unless($thread->isParticipant($user), 403);
        $this->messaging->markRead($thread, $user);

        $thread->load(['messages.sender', 'listing.photos', 'booking', 'guest', 'host']);

        return response()->json([
            ...$this->presentThread($thread, $user),
            'messages' => $thread->messages->map(fn (Message $m) => $this->presentMessage($thread, $m, $user))->values(),
        ]);
    }

    public function forBooking(Request $request, Booking $booking): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$booking->customer_id, $booking->host_id], true), 403);

        return $this->show($request, $this->messaging->threadFor($booking));
    }

    public function store(Request $request, MessageThread $thread): JsonResponse
    {
        $user = $request->user();
        abort_unless($thread->isParticipant($user), 403);
        abort_if($thread->is_closed, 403, 'This conversation is closed.');

        $data = $request->validate(\App\Services\Messaging\MessageMedia::rules(), \App\Services\Messaging\MessageMedia::messages());
        $media = \App\Services\Messaging\MessageMedia::store($thread, $request);
        $result = $this->messaging->send($thread, $user, (string) ($data['body'] ?? ''), $media);

        return response()->json([
            'message' => $this->presentMessage($thread, $result['message']->load('sender'), $user),
            'warning' => $result['warning'],
        ], 201);
    }

    private function presentThread(MessageThread $t, $user): array
    {
        $other = $t->counterpart($user);
        $isHost = $user->id === $t->host_id;
        $last = $t->relationLoaded('messages') ? $t->messages->sortByDesc('id')->first() : null;
        $photo = $t->listing?->photos?->first();

        return [
            'id' => $t->id,
            'as' => $isHost ? 'host' : 'guest',
            'is_closed' => $t->is_closed,
            'unread' => $t->unreadFor($user),
            'last_message_at' => $t->last_message_at?->toIso8601String(),
            'last_message' => $last?->body ? mb_strimwidth($t->bodyFor($user, $last), 0, 120, '…') : null,
            'other' => [
                'name' => $isHost ? ($other?->name ?? 'Guest') : ($t->host?->hostProfile?->display_name ?? $other?->name ?? 'Host'),
                'avatar_url' => $other?->avatarUrl(),
            ],
            'listing' => $t->listing ? [
                'id' => $t->listing->public_id,
                'title' => $t->listing->title,
                'photo' => $photo ? Storage::disk('public')->url($photo->path) : null,
            ] : null,
            'booking' => $t->booking ? [
                'reference' => $t->booking->reference,
                'status' => $t->booking->status->value,
                'check_in' => $t->booking->check_in_date->toDateString(),
                'check_out' => $t->booking->check_out_date->toDateString(),
            ] : null,
        ];
    }

    private function presentMessage(MessageThread $t, Message $m, $user): array
    {
        return [
            'id' => $m->id,
            'body' => $t->bodyFor($user, $m),
            'mine' => $m->sender_id === $user->id,
            'is_system' => $m->is_system,
            'sender' => $m->is_system ? 'UrbanBnB' : ($m->sender?->name ?? ''),
            'flagged' => $m->isFlagged(),
            'attachment' => $t->hidesMediaFrom($user, $m) ? null : \App\Services\Messaging\MessageMedia::present($m),
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
