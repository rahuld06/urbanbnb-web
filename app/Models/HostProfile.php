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

    protected $hidden = ['razorpayx_contact_id', 'razorpayx_fund_account_id', 'bank_validation_id',
        'pan_encrypted', 'bank_account_number_encrypted', 'vpa_encrypted'];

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
            // Encrypted with APP_KEY; never shown in full anywhere.
            'pan_encrypted' => 'encrypted',
            'bank_account_number_encrypted' => 'encrypted',
            'vpa_encrypted' => 'encrypted',
            'razorpay_route_updated_at' => 'datetime',
        ];
    }

    /** Photo ID kinds a host may give; only the last 4 characters of its number are kept. */
    public const ID_TYPES = [
        'aadhaar' => 'Aadhaar', 'passport' => 'Passport', 'voter_id' => 'Voter ID', 'driving_licence' => 'Driving licence',
    ];

    /**
     * Tax and legal details still missing, as words for the host and the admin.
     * Needed for TDS (PAN), invoices (legal name, address) and the host agreement.
     *
     * @return list<string>
     */
    public function legalDetailsMissing(): array
    {
        return array_keys(array_filter([
            'legal name as on PAN' => blank($this->legal_name),
            'PAN number' => blank($this->pan_last4),
            'date of birth' => blank($this->user?->date_of_birth),
            'home address' => blank($this->residence_address) || blank($this->residence_pincode)
                || blank($this->residence_city) || blank($this->residence_state),
            'photo ID type and last 4 digits' => blank($this->id_document_type) || blank($this->id_number_last4),
            'host agreement' => $this->agreement_accepted_at === null,
        ]));
    }

    /** Admin-verified GSTIN: the host pays their own room GST and UrbanBnB collects TCS. */
    public function isGstRegistered(): bool
    {
        return filled($this->gstin) && (bool) $this->is_gstin_verified;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** The host's KYC files, reachable straight from the profile. */
    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'user_id', 'user_id')->latest();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** Approved AND payable through the given (or configured) payout driver. */
    public function canReceivePayouts(?PayoutDriver $driver = null): bool
    {
        return $this->status === HostStatus::Approved
            && app(PaymentManager::class)->payouts($driver)->isReady($this);
    }
}
