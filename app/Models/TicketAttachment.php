<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketAttachment extends Model
{
    protected $guarded = ['id'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class, 'ticket_message_id');
    }

    public function humanSize(): string
    {
        $kb = $this->size_bytes / 1024;

        return $kb < 1024 ? round($kb).' KB' : round($kb / 1024, 1).' MB';
    }
}
