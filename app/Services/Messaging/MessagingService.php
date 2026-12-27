<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\Booking;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\User;
use App\Notifications\NewMessage;
use Illuminate\Support\Facades\DB;

final class MessagingService
{
    public function __construct(private readonly OffPlatformDetector $detector) {}

    /** The thread for a booking, created on first use. */
    public function threadFor(Booking $booking): MessageThread
    {
        return MessageThread::query()->firstOrCreate(
            ['booking_id' => $booking->id],
            [
                'listing_id' => $booking->listing_id,
                'guest_id' => $booking->customer_id,
                'host_id' => $booking->host_id,
            ],
        );
    }

    /** @return array{message: Message, warning: ?string} */
    /** @param array<string, mixed>|null $media columns from MessageMedia::store() */
    public function send(MessageThread $thread, User $sender, string $body, ?array $media = null): array
    {
        abort_unless($thread->isParticipant($sender), 403);

        $flags = $this->detector->inspect($body);

        $message = DB::transaction(function () use ($thread, $sender, $body, $flags, $media) {
            $message = $thread->messages()->create([
                'sender_id' => $sender->id,
                'body' => trim($body),
                'flags' => $flags ?: null,
                ...($media ?? []),
            ]);

            // The unread count belongs to whoever did not send it.
            $isGuest = $sender->id === $thread->guest_id;

            $thread->forceFill([
                'last_message_at' => now(),
                'guest_unread' => $isGuest ? $thread->guest_unread : $thread->guest_unread + 1,
                'host_unread' => $isGuest ? $thread->host_unread + 1 : $thread->host_unread,
            ])->save();

            return $message;
        });

        $thread->counterpart($sender)?->notify(new NewMessage($thread, $message));

        $hidden = $sender->id === $thread->host_id && $thread->hidesHostContact()
            && ($media !== null || \App\Support\ContactDetails::in($body));

        return ['message' => $message, 'warning' => $hidden
            ? 'Sent. The guest will see phone numbers, emails, links, photos and videos once the booking is confirmed and paid.'
            : $this->detector->warningFor($flags)];
    }

    /** Written by the platform, so both sides share the same record of events. */
    public function system(MessageThread $thread, string $body): Message
    {
        return $thread->messages()->create([
            'sender_id' => null,
            'body' => $body,
            'is_system' => true,
        ]);
    }

    public function markRead(MessageThread $thread, User $reader): void
    {
        abort_unless($thread->isParticipant($reader), 403);

        $thread->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $reader->id)
            ->update(['read_at' => now()]);

        $thread->forceFill(
            $reader->id === $thread->guest_id ? ['guest_unread' => 0] : ['host_unread' => 0],
        )->save();

        // Reading the conversation also clears its "new message" notifications.
        $reader->unreadNotifications()
            ->where('type', \App\Notifications\NewMessage::class)
            ->get()
            ->filter(fn ($n) => (int) ($n->data['thread'] ?? 0) === $thread->id)
            ->each->markAsRead();
    }

    public function unreadCount(User $user): int
    {
        return (int) MessageThread::query()
            ->for($user)
            ->selectRaw('COALESCE(SUM(CASE WHEN guest_id = ? THEN guest_unread ELSE host_unread END), 0) AS total', [$user->id])
            ->value('total');
    }
}
