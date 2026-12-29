<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\Listing */
class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isOwner = $request->user()?->id === $this->host_id;

        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'category' => $this->category->value,
            'locality' => $this->locality,
            'city' => $this->city,
            'country_code' => $this->country_code,
            // Exact address only for the owner; guests get it after confirmation (separate endpoint).
            'address_line1' => $this->when($isOwner, $this->address_line1),
            'address_line2' => $this->when($isOwner, $this->address_line2),
            'state' => $this->state,
            'postal_code' => $this->when($isOwner, $this->postal_code),
            'timezone' => $this->when($isOwner, $this->timezone),
            // Guests are charged this, so they must see it before booking.
            'security_deposit_minor' => $this->security_deposit_minor,
            'extra_guest_fee_minor' => $this->extra_guest_fee_minor,
            'base_guests' => $this->base_guests,
            'house_rules' => [
                'text' => $this->house_rules,
                'pets_allowed' => (bool) $this->pets_allowed,
                'smoking_allowed' => (bool) $this->smoking_allowed,
                'parties_allowed' => (bool) $this->parties_allowed,
                'quiet_hours_start' => $this->quiet_hours_start ? substr((string) $this->quiet_hours_start, 0, 5) : null,
                'quiet_hours_end' => $this->quiet_hours_end ? substr((string) $this->quiet_hours_end, 0, 5) : null,
            ],
            // Private (Wi-Fi, door code): guests get it in the booking chat once confirmed.
            'guidebook' => $this->when($isOwner, $this->guidebook),
            'cancellation_policy' => [
                'key' => $this->cancellation_policy,
                'summary' => \App\Services\Cancellation\CancellationTiers::find($this->cancellation_policy)['summary'],
            ],
            'units' => $this->whenLoaded('units', fn () => $this->units->where('is_active', true)->values()->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'description' => $u->description,
                'max_guests' => $u->max_guests,
                'bedrooms' => $u->bedrooms,
                'beds' => $u->beds,
                'nightly_price_minor' => $u->priceMinor($this->resource),
            ])),
            'latitude' => $isOwner ? (float) $this->latitude : round((float) $this->latitude, 2),
            'longitude' => $isOwner ? (float) $this->longitude : round((float) $this->longitude, 2),
            'max_guests' => $this->max_guests,
            'bedrooms' => $this->bedrooms,
            'beds' => $this->beds,
            'bathrooms' => (float) $this->bathrooms,
            'amenities' => $this->amenities ?? [],
            'currency' => $this->currency,
            'nightly_price_minor' => $this->nightly_price_minor,
            'cleaning_fee_minor' => $this->cleaning_fee_minor,
            'instant_book' => $this->instant_book,
            'check_in_time' => $this->check_in_time ? substr((string) $this->check_in_time, 0, 5) : null,
            'check_out_time' => $this->check_out_time ? substr((string) $this->check_out_time, 0, 5) : null,
            'min_nights' => $this->min_nights ? (int) $this->min_nights : 1,
            'max_nights' => $this->max_nights ? (int) $this->max_nights : null,
            'rating_avg' => (float) $this->rating_avg,
            'rating_count' => $this->rating_count,
            'status' => $this->when($isOwner, $this->status->value),
            'rejection_reason' => $this->when($isOwner, $this->rejection_reason),
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => Storage::disk('public')->url($p->path),
                'caption' => $p->caption,
            ])),
            'host' => $this->whenLoaded('host', fn () => [
                'name' => $this->host->hostProfile?->display_name ?? $this->host->name,
                'is_identity_verified' => $this->host->is_identity_verified,
                'trust_score' => (float) ($this->host->hostProfile?->trust_score ?? 0),
            ]),
        ];
    }
}
