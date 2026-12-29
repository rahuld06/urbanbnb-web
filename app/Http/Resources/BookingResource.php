<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Booking */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isHost = $request->user()?->id === $this->host_id;
        $isGuest = $request->user()?->id === $this->customer_id;
        $confirmed = in_array($this->status->value, ['confirmed', 'checked_in', 'completed'], true);
        $escrow = $this->whenLoaded('escrowTransaction');

        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            'check_in' => $this->check_in_date->toDateString(),
            'check_out' => $this->check_out_date->toDateString(),
            'nights' => $this->nights,
            'guests' => $this->guests_count,
            'currency' => $this->currency,
            'nightly_rate_minor' => $this->nightly_rate_minor,
            'subtotal_minor' => $this->subtotal_minor,
            'cleaning_fee_minor' => $this->cleaning_fee_minor,
            'extra_guest_fee_minor' => $this->extra_guest_fee_minor,
            'security_deposit_minor' => $this->security_deposit_minor,
            'service_fee_minor' => $this->guest_service_fee_minor,
            'fee_gst_minor' => (int) $this->fee_gst_minor,
            'room_gst_minor' => (int) $this->room_gst_minor,
            'room_gst_rate_bps' => (int) $this->room_gst_bps,
            'gst_minor' => (int) $this->fee_gst_minor + (int) $this->room_gst_minor,
            'unit_id' => $this->unit_id,
            'cancellation_policy' => $this->cancellation_policy,
            'cancel_note' => $this->when($isGuest && $this->relationLoaded('escrowTransaction')
                && in_array($this->status->value, ['pending_payment', 'requested', 'confirmed'], true),
                fn () => app(\App\Services\BookingService::class)->cancelNote($this->resource)),
            'cancellation_refund_minor' => $this->when($this->cancellation_refund_minor !== null, $this->cancellation_refund_minor),
            'total_minor' => $this->total_price_minor,
            'payment_status' => $this->paymentStatus(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'inspections' => $this->whenLoaded('inspections', fn () => $this->inspections->map->present()->values()),
            'guest_kyc' => $this->when($this->relationLoaded('customer') && $request->user()?->id === $this->host_id,
                fn () => $this->customer?->guestKycState()),
            'payment_status_label' => $this->paymentStatusLabel(),
            'host_response_due_at' => $this->host_response_due_at?->toIso8601String(),
            'scheduled_arrival_at' => $this->scheduled_arrival_at?->toIso8601String(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason ?? null,
            'listing' => ListingResource::make($this->whenLoaded('listing')),
            // The exact address is only shared once the host has accepted.
            'address' => $this->when($isGuest && $confirmed && $this->relationLoaded('listing'), fn () => [
                'full' => $this->listing->fullAddress(),
                'directions_url' => $this->listing->directionsUrl(true),
            ]),
            'host_name' => $this->when($isGuest && $this->relationLoaded('listing') && $this->listing->relationLoaded('host'),
                fn () => $this->listing->host->hostProfile?->display_name ?? $this->listing->host->name),
            'has_review' => $this->when($this->relationLoaded('review'), fn () => $this->review !== null),
            'can_review' => $this->when($isGuest, fn () => app(\App\Services\Reviews\ReviewService::class)->canReview($this->resource, $request->user())),
            'guest' => $this->when($isHost && $this->relationLoaded('customer'), fn () => [
                'name' => $this->customer->name,
                'avatar_path' => $this->customer->avatar_path,
                'is_identity_verified' => $this->customer->is_identity_verified,
            ]),
            'escrow' => $this->when($escrow instanceof \App\Models\EscrowTransaction, fn () => [
                'reference' => $escrow->reference,
                'status' => $escrow->status->value,
                'release_eligible_at' => $escrow->release_eligible_at?->toIso8601String(),
                'released_at' => $escrow->released_at?->toIso8601String(),
                // Host-only figures
                'host_payout_minor' => $this->when($isHost, $escrow->host_payout_minor),
                'platform_commission_minor' => $this->when($isHost, $escrow->platform_commission_minor),
            ]),
        ];
    }
}
