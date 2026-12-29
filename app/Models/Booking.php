<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    /** Every field is written by BookingService; nothing is mass-assignable from requests. */
    protected $guarded = ['*'];

    protected $hidden = ['check_in_code_hash', 'check_in_code_encrypted'];

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** The cancellation terms this booking was made under. @return array{label: string, summary: string, steps: array} */
    public function cancellationTerms(): array
    {
        return $this->cancellation_terms ?? \App\Services\Cancellation\CancellationTiers::find($this->cancellation_policy);
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'check_in_code_encrypted' => 'encrypted',
            'check_in_date' => 'date',
            'check_out_date' => 'date',
            'nightly_rate_minor' => 'integer',
            'subtotal_minor' => 'integer',
            'cleaning_fee_minor' => 'integer',
            'guest_service_fee_minor' => 'integer',
            'fee_gst_minor' => 'integer',
            'room_gst_minor' => 'integer',
            'commission_gst_minor' => 'integer',
            'room_gst_bps' => 'integer',
            'total_price_minor' => 'integer',
            'extra_guest_fee_minor' => 'integer',
            'security_deposit_minor' => 'integer',
            'cancellation_terms' => 'array',
            'host_response_due_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'scheduled_arrival_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_review_reminder_at' => 'datetime',
            'last_guest_review_reminder_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id')->withTrashed();
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withTrashed();
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(StayInspection::class);
    }

    public function escrowTransaction(): HasOne
    {
        return $this->hasOne(EscrowTransaction::class);
    }

    public function nights(): HasMany
    {
        return $this->hasMany(ListingNight::class);
    }

    /**
     * A link that opens this stay in Google Calendar, pre-filled.
     *
     * Dates are all-day and the end is exclusive, which is how Google reads
     * them: a 10th-to-13th event covers three nights and leaves the 13th free.
     */
    public function googleCalendarUrl(): string
    {
        $confirmed = in_array($this->status->value, ['confirmed', 'checked_in', 'completed'], true);

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->listing->title,
            'dates' => $this->check_in_date->format('Ymd').'/'.$this->check_out_date->format('Ymd'),
            'location' => $confirmed ? $this->listing->fullAddress() : $this->listing->area,
            'details' => 'UrbanBNB booking '.$this->reference.'. '
                .$this->guests_count.' guests. '
                .($confirmed ? 'Your check-in code is on your trips page.' : 'Waiting for the host to confirm.')
                .' '.route('trips'),
        ]);
    }

    public function messageThread(): HasOne
    {
        return $this->hasOne(MessageThread::class);
    }

    public function guestReview(): HasOne
    {
        return $this->hasOne(GuestReview::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('issued_at');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    /**
     * What happened to the guest's money, read from the escrow record, which only
     * becomes "held" after a signature-verified, captured Razorpay payment.
     *
     *   unpaid              no payment, or it failed
     *   authorised          the bank holds it while the host decides; not taken yet
     *   not_charged         the hold was released (declined, expired, cancelled before capture)
     *   paid                captured
     *   refunded / partially_refunded
     */
    public function paymentStatus(): string
    {
        $e = $this->escrowTransaction;

        return match ($e?->status) {
            \App\Enums\EscrowStatus::Authorized => 'authorised',
            \App\Enums\EscrowStatus::Voided => $e->gateway_payment_id ? 'not_charged' : 'unpaid',
            \App\Enums\EscrowStatus::HeldInEscrow, \App\Enums\EscrowStatus::Disputed,
            \App\Enums\EscrowStatus::PayoutProcessing, \App\Enums\EscrowStatus::ReleasedToHost
                => $e->refunded_amount_minor > 0 ? 'partially_refunded' : 'paid',
            \App\Enums\EscrowStatus::RefundedToCustomer
                => $e->refunded_amount_minor > 0 && $e->refunded_amount_minor < $e->gross_amount_minor ? 'partially_refunded' : 'refunded',
            default => 'unpaid',   // awaiting payment, failed, or no escrow at all
        };
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->paymentStatus()) {
            'authorised' => 'Payment authorised, not yet taken',
            'not_charged' => 'Not charged',
            'paid' => 'Paid',
            'partially_refunded' => 'Paid, partly refunded',
            'refunded' => 'Refunded',
            default => 'Not paid',
        };
    }

    /** Has the guest's money actually been taken (or held by their bank for this stay)? */
    public function isPaid(): bool
    {
        return in_array($this->paymentStatus(), ['authorised', 'paid', 'partially_refunded'], true);
    }
}
