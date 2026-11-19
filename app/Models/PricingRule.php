<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', now()));
    }

    /** Does this rule apply to this listing at all? */
    public function appliesTo(Listing $listing): bool
    {
        return match ($this->scope) {
            'listing' => $this->listing_id === $listing->id,
            'city' => strcasecmp((string) $this->scope_value, (string) $listing->city) === 0,
            default => true,
        };
    }

    public function describe(): string
    {
        $change = $this->adjustment_type === 'percent'
            ? ($this->adjustment_bps >= 0 ? '+' : '').round($this->adjustment_bps / 100, 2).'%'
            : ($this->adjustment_minor >= 0 ? '+' : '').'₹'.number_format(abs($this->adjustment_minor) / 100);

        return match ($this->rule_type) {
            'weekend' => 'Weekend nights '.$change,
            'season' => 'Between '.($this->effective_from?->format('j M') ?? '—')
                .' and '.($this->effective_until?->format('j M') ?? '—').': '.$change,
            'occupancy' => 'When the city is over '.($this->conditions['threshold'] ?? 80).'% booked: '.$change,
            'last_minute' => 'Booked within '.($this->conditions['days'] ?? 3).' days of arrival: '.$change,
            'early_bird' => 'Booked more than '.($this->conditions['days'] ?? 60).' days ahead: '.$change,
            'length_of_stay' => 'Stays of '.($this->conditions['nights'] ?? 7).' nights or more: '.$change,
            default => $change,
        };
    }
}
