<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingNight extends Model
{
    protected $fillable = [
        'listing_id', 'unit_id', 'night', 'booking_id', 'source',
        // Set when an external calendar claimed this night, so the block can be
        // released again if that event disappears.
        'calendar_feed_id', 'external_uid',
        // A host's own reservation (taken by phone, walk-in…) and its note.
        'guest_name', 'label',
    ];

    protected function casts(): array
    {
        return ['night' => 'date'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function calendarFeed(): BelongsTo
    {
        return $this->belongsTo(CalendarFeed::class);
    }
}
