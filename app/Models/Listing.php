<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Listing extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    /** status, host_id and moderation fields are set by code, never by request input. */
    protected $fillable = [
        'title', 'slug', 'description', 'category',
        'address_line1', 'address_line2', 'locality', 'city', 'state',
        'country_code', 'postal_code', 'latitude', 'longitude', 'timezone',
        'max_guests', 'bedrooms', 'beds', 'bathrooms', 'amenities',
        'currency', 'nightly_price_minor', 'cleaning_fee_minor', 'security_deposit_minor',
        'check_in_time', 'check_out_time', 'min_nights', 'max_nights', 'custom_amenities', 'pets_allowed', 'booking_policy', 'instant_book',
        'arrival_days', 'departure_days', 'preparation_days',
        'house_rules', 'guidebook', 'smoking_allowed', 'parties_allowed', 'quiet_hours_start', 'quiet_hours_end',
        'base_guests', 'extra_guest_fee_minor', 'cancellation_policy',
    ];

    /** HasUlids fills public_id only; the primary key stays auto-increment. */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** Every stay gets the secret for its calendar export link (calendar/{token}.ics). */
    protected static function booted(): void
    {
        static::creating(function (Listing $listing) {
            $listing->ical_token ??= \Illuminate\Support\Str::random(40);
        });
    }

    /** The token, created on first use for stays saved before it was set automatically. */
    public function icalToken(): string
    {
        if (! $this->ical_token) {
            $this->forceFill(['ical_token' => \Illuminate\Support\Str::random(40)])->saveQuietly();
        }

        return $this->ical_token;
    }

    protected function casts(): array
    {
        return [
            'arrival_days' => 'array',
            'departure_days' => 'array',
            'status' => ListingStatus::class,
            'category' => ListingCategory::class,
            'amenities' => 'array',
            'custom_amenities' => 'array',
            'pets_allowed'     => 'boolean',
            'smoking_allowed' => 'boolean',
            'parties_allowed' => 'boolean',
            'base_guests' => 'integer',
            'extra_guest_fee_minor' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'bathrooms' => 'decimal:1',
            'rating_avg' => 'decimal:2',
            'nightly_price_minor' => 'integer',
            'cleaning_fee_minor' => 'integer',
            'security_deposit_minor' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id')->withTrashed();
    }

    /** Weekday names for the days a stay may start, or null when any day is fine. */
    public function arrivalDayNames(): ?string
    {
        return $this->dayNames($this->arrival_days);
    }

    public function departureDayNames(): ?string
    {
        return $this->dayNames($this->departure_days);
    }

    private function dayNames(?array $days): ?string
    {
        if (empty($days) || count($days) === 7) {
            return null;
        }

        $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

        return collect($days)->sort()->map(fn (int $day) => $names[$day] ?? '')->join(', ');
    }

    public function calendarFeeds(): HasMany
    {
        return $this->hasMany(CalendarFeed::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('is_published', true)->latest();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ListingPhoto::class)->orderBy('position');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(ListingUnit::class)->orderBy('position')->orderBy('id');
    }

    /** True when guests book a room rather than the whole place. */
    public function hasUnits(): bool
    {
        return $this->units()->active()->exists();
    }

    public function nights(): HasMany
    {
        return $this->hasMany(ListingNight::class);
    }

    /** Coarse coordinates for the pre-booking map (~1km area, never the front door). */
    public function approximateCoordinates(): array
    {
        return [round((float) $this->latitude, 2), round((float) $this->longitude, 2)];
    }

    public function exactCoordinates(): array
    {
        return [(float) $this->latitude, (float) $this->longitude];
    }

    /** Full address, only shown to the host and to guests with a confirmed booking. */
    /** Neighbourhood and city: shown before a booking is confirmed, instead of the exact address. */
    protected function area(): Attribute
    {
        return Attribute::get(fn () => collect([$this->locality, $this->city])->filter()->implode(', '));
    }

    public function fullAddress(): string
    {
        return collect([$this->address_line1, $this->address_line2, $this->locality,
            $this->city, $this->state, $this->postal_code])->filter()->implode(', ');
    }

    /** Opens turn-by-turn directions in Google Maps. Needs no API key. */
    public function directionsUrl(bool $exact = false): string
    {
        [$lat, $lng] = $exact ? $this->exactCoordinates() : $this->approximateCoordinates();

        return 'https://www.google.com/maps/dir/?api=1&destination='.$lat.','.$lng;
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ListingStatus::Approved);
    }

    /**
     * Listings that can take a stay in [checkIn, checkOut).
     *
     * A whole-property listing is free when no night of the stay is taken. A
     * listing with rooms is free when no night is blocked for the whole
     * property (unit_id 0) AND at least one active room is free for every night.
     */
    public function scopeAvailableBetween(Builder $query, string $checkIn, string $checkOut): Builder
    {
        $taken = fn (Builder $q) => $q->where('night', '>=', $checkIn)->where('night', '<', $checkOut);

        return $query
            ->whereDoesntHave('nights', fn (Builder $q) => $q->where('unit_id', 0)->where(fn ($w) => $taken($w)))
            ->where(function (Builder $q) use ($checkIn, $checkOut) {
                // No rooms at all: the property-wide check above is enough.
                $q->whereDoesntHave('units', fn (Builder $u) => $u->where('is_active', true))
                    // Or some room has none of its nights taken.
                    ->orWhereHas('units', fn (Builder $u) => $u->where('is_active', true)
                        ->whereNotExists(fn ($n) => $n->selectRaw('1')->from('listing_nights')
                            ->whereColumn('listing_nights.unit_id', 'listing_units.id')
                            ->where('night', '>=', $checkIn)->where('night', '<', $checkOut)));
            });
    }

    /** House rules as short lines for the listing page. @return list<string> */
    public function houseRuleLines(): array
    {
        $lines = [
            $this->smoking_allowed ? 'Smoking is allowed' : 'No smoking',
            $this->parties_allowed ? 'Events and parties are allowed' : 'No parties or events',
            $this->pets_allowed ? 'Pets are welcome' : 'No pets',
        ];

        if ($this->quiet_hours_start && $this->quiet_hours_end) {
            $lines[] = 'Quiet hours '.substr((string) $this->quiet_hours_start, 0, 5).' to '.substr((string) $this->quiet_hours_end, 0, 5);
        }

        return $lines;
    }

    public function requiresIlp(): bool
    {
        return in_array(strtolower($this->state ?? ''), ['manipur', 'mizoram']);
    }
}
