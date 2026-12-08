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
            'captured_at' => 'datetime',
        ];
    }

    /** Google Maps link to where a live photo was taken. */
    public function mapsUrl(): ?string
    {
        return $this->latitude !== null ? 'https://www.google.com/maps?q='.(float) $this->latitude.','.(float) $this->longitude : null;
    }

    /** "On map · ±20 m · 3.4 km from their first listing" for the admin. */
    public function locationLabel(): ?string
    {
        if ($this->latitude === null) {
            return null;
        }
        $parts = ['On map'];
        if ($this->location_accuracy_m) {
            $parts[] = '±'.$this->location_accuracy_m.' m';
        }
        $listing = Listing::query()->where('host_id', $this->user_id)->whereNotNull('latitude')->oldest()->first(['latitude', 'longitude']);
        if ($listing) {
            [$a, $b] = [deg2rad((float) $this->latitude), deg2rad((float) $listing->latitude)];
            $dLng = deg2rad((float) $listing->longitude - (float) $this->longitude);
            $km = 6371 * acos(min(1, sin($a) * sin($b) + cos($a) * cos($b) * cos($dLng)));
            $parts[] = number_format($km, 1).' km from their first listing';
        }

        return implode(' · ', $parts);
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
