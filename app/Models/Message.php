<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'flags' => 'array', 'read_at' => 'datetime', 'captured_at' => 'datetime',
            'video_ms' => 'integer', 'location_accuracy_m' => 'integer'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(MessageThread::class, 'message_thread_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function isFlagged(): bool
    {
        return ! empty($this->flags);
    }
}
