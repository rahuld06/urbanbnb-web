<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MessageThread extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'is_closed' => 'boolean'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guest_id')->withTrashed();
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->oldest();
    }

    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('guest_id', $user->id)->orWhere('host_id', $user->id));
    }

    public function isParticipant(User $user): bool
    {
        return in_array($user->id, [$this->guest_id, $this->host_id], true);
    }

    /** The host's contact details and photos stay hidden from the guest until the booking is confirmed and paid. */
    public function hidesHostContact(): bool
    {
        return ! in_array($this->booking?->status->value, ['confirmed', 'checked_in', 'completed'], true);
    }

    /** Whether this person may not see the message's photo or video yet (it can carry the exact location). */
    public function hidesMediaFrom(User $viewer, Message $message): bool
    {
        return $message->attachment_path !== null && $this->isLimited($viewer, $message);
    }

    public function bodyFor(User $viewer, Message $message): string
    {
        $body = (string) $message->body;

        if (! $this->isLimited($viewer, $message)) {
            return $body;
        }

        return trim(($message->attachment_path !== null ? "[{$message->attachment_kind} hidden until your booking is confirmed]\n" : '')
            .\App\Support\ContactDetails::hide($body));
    }

    private function isLimited(User $viewer, Message $message): bool
    {
        return $message->sender_id === $this->host_id && $viewer->id !== $this->host_id && $this->hidesHostContact();
    }

    /** The other person, from this user's point of view. */
    public function counterpart(User $user): ?User
    {
        return $user->id === $this->guest_id ? $this->host : $this->guest;
    }

    public function unreadFor(User $user): int
    {
        return $user->id === $this->guest_id ? $this->guest_unread : $this->host_unread;
    }
}
