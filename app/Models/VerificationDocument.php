<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationDocument extends Model
{
    protected $guarded = ['id'];

    /** The storage path is never exposed to clients. */
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'type' => VerificationDocumentType::class,
            'status' => VerificationStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', VerificationStatus::Pending);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
