<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EscrowStatus;
use App\Enums\PaymentProvider;
use App\Enums\PayoutDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EscrowTransaction extends Model
{
    /** Status and amounts change only through EscrowService. */
    protected $guarded = ['*'];

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    protected function casts(): array
    {
        return [
            'status' => EscrowStatus::class,
            'gateway' => PaymentProvider::class,
            'payout_driver' => PayoutDriver::class,
            'payout_attempt' => 'integer',
            'payout_initiated_at' => 'datetime',
            'gross_amount_minor' => 'integer',
            'guest_service_fee_minor' => 'integer',
            'tax_minor' => 'integer',
            'room_gst_minor' => 'integer',
            'room_gst_to_host_minor' => 'integer',
            'commission_gst_minor' => 'integer',
            'tcs_minor' => 'integer',
            'tax_refunded_minor' => 'integer',
            'commission_rate_bps' => 'integer',
            'platform_commission_minor' => 'integer',
            'host_payout_minor' => 'integer',
            'settlement_host_payout_minor' => 'integer',
            'refunded_amount_minor' => 'integer',
            'deposit_minor' => 'integer',
            'deposit_returned_minor' => 'integer',
            'deposit_claim_minor' => 'integer',
            'deposit_awarded_minor' => 'integer',
            'deposit_claimed_at' => 'datetime',
            'deposit_settled_at' => 'datetime',
            'deposit_award_paid_at' => 'datetime',
            'release_attempts' => 'integer',
            'authorized_at' => 'datetime',
            'authorization_expires_at' => 'datetime',
            'held_at' => 'datetime',
            'release_eligible_at' => 'datetime',
            'released_at' => 'datetime',
            'refunded_at' => 'datetime',
            'frozen_at' => 'datetime',
            'last_release_attempt_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id')->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(EscrowEvent::class)->orderBy('id');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    /** What the host is owed now: the original payout, or less after a dispute. */
    public function payableToHostMinor(): int
    {
        return $this->settlement_host_payout_minor ?? $this->host_payout_minor;
    }

    /** Deposit money still sitting with the platform, unreturned and unawarded. */
    public function depositOutstandingMinor(): int
    {
        return max(0, $this->deposit_minor - $this->deposit_returned_minor - $this->deposit_awarded_minor);
    }

    public function scopePayoutsToReconcile(Builder $query): Builder
    {
        return $query
            ->where('status', EscrowStatus::PayoutProcessing)
            // Manual payouts finish when an admin records the UTR; there is nothing to ask a gateway.
            ->where('payout_driver', '!=', \App\Enums\PayoutDriver::Manual->value)
            ->where('payout_initiated_at', '<=', now()->subMinutes((int) config('payments.reconcile_after_minutes')));
    }

    public function scopeDueForRelease(Builder $query): Builder
    {
        return $query
            ->where('status', EscrowStatus::HeldInEscrow)
            ->whereNotNull('release_eligible_at')
            ->where('release_eligible_at', '<=', now())
            ->whereNull('frozen_at');
    }
}
