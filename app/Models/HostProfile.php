<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HostStatus;
use App\Enums\PayoutDriver;
use App\Services\Payments\PaymentManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HostProfile extends Model
{
    protected $fillable = ['display_name', 'bio', 'gstin'];

    protected $hidden = ['razorpayx_contact_id', 'razorpayx_fund_account_id', 'bank_validation_id'];

    protected function casts(): array
    {
        return [
            'status' => HostStatus::class,
            'is_gstin_verified' => 'boolean',
            'is_property_docs_verified' => 'boolean',
            'is_bank_mandate_verified' => 'boolean',
            'stripe_details_submitted' => 'boolean',
            'stripe_charges_enabled' => 'boolean',
            'stripe_payouts_enabled' => 'boolean',
            'trust_score' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'bank_validated_at' => 'datetime',
            'payout_destination_changed_at' => 'datetime',
            'razorpay_route_active' => 'boolean',
            'agreement_accepted_at' => 'datetime',
            'onboarding' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The host's KYC files, reachable straight from the profile. */
    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'user_id', 'user_id')->latest();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Approved AND payable through the given (or configured) payout driver. */
    public function canReceivePayouts(?PayoutDriver $driver = null): bool
    {
        return $this->status === HostStatus::Approved
            && app(PaymentManager::class)->payouts($driver)->isReady($this);
    }
}
