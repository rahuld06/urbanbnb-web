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

    protected $hidden = ['check_in_code_hash'];

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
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
            'host_response_due_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'scheduled_arrival_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_review_reminder_at' => 'datetime',
            'last_guest_review_reminder_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withTrashed();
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
}
