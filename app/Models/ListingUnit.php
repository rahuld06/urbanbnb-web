<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bookable room or unit inside one property (a homestay with three rooms). */
class ListingUnit extends Model
{
    protected $fillable = [
        'name', 'description', 'max_guests', 'bedrooms', 'beds', 'nightly_price_minor', 'is_active', 'position',
    ];

    protected function casts(): array
    {
        return [
            'max_guests' => 'integer',
            'nightly_price_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** The price this room is sold at: its own, or the property's. */
    public function priceMinor(Listing $listing): int
    {
        return $this->nightly_price_minor ?? $listing->nightly_price_minor;
    }
}
