<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarFeed extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_synced_at' => 'datetime',
            'last_attempted_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function nights(): HasMany
    {
        return $this->hasMany(ListingNight::class);
    }

    /**
     * Is this feed due?
     *
     * A failing feed is backed off: each consecutive failure doubles the wait,
     * up to six hours. Hammering a dead URL every hour achieves nothing and
     * makes the other platform's rate limits our problem.
     */
    public function isDue(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->last_attempted_at === null) {
            return true;
        }

        $wait = $this->sync_interval_minutes;

        if ($this->consecutive_failures > 0) {
            $wait = min($wait * (2 ** min($this->consecutive_failures, 5)), 360);
        }

        return $this->last_attempted_at->addMinutes($wait)->isPast();
    }

    public function nextDueAt(): ?\Carbon\CarbonInterface
    {
        if ($this->last_attempted_at === null) {
            return null;
        }

        $wait = $this->consecutive_failures > 0
            ? min($this->sync_interval_minutes * (2 ** min($this->consecutive_failures, 5)), 360)
            : $this->sync_interval_minutes;

        return $this->last_attempted_at->copy()->addMinutes($wait);
    }
}
