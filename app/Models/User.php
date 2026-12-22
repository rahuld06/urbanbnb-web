<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdminRole;
use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** role and verification flags are deliberately NOT fillable (no mass-assignment escalation). */
    protected $fillable = [
        'name', 'email', 'phone', 'password', 'avatar_path',
        'date_of_birth', 'country', 'preferred_language',
        'emergency_contact_name', 'emergency_contact_phone', 'notification_preferences', 'channel_preferences',
    ];

    protected $hidden = ['password', 'remember_token', 'kyc_provider_reference'];

    /**
     * A host needs both a verified mobile number and a verified email before KYC.
     *
     * @return list<string>
     */
    public function contactsMissing(): array
    {
        return array_keys(array_filter([
            'verified mobile number' => blank($this->phone) || ! $this->is_phone_verified,
            'verified email' => str_ends_with((string) $this->email, '@users.urbanbnb.invalid')
                || ! ($this->is_email_verified || $this->email_verified_at !== null),
        ]));
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'notification_preferences' => 'array',
            'channel_preferences' => 'array',
            'deactivated_at' => 'datetime',
            'role' => UserRole::class,
            'admin_role' => AdminRole::class,
            'partner_status' => PartnerStatus::class,
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'identity_verified_at' => 'datetime',
            'is_email_verified' => 'boolean',
            'is_phone_verified' => 'boolean',
            'whatsapp_opt_in_at' => 'datetime',
            'is_identity_verified' => 'boolean',
            'is_pan_verified' => 'boolean',
            'is_aadhaar_verified' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    public function hostProfile(): HasOne
    {
        return $this->hasOne(HostProfile::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'host_id');
    }

    /** Bookings this user made as a guest. */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    /** Bookings received on this user's listings. */
    public function hostedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'host_id');
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class)->latest();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('issued_at');
    }

    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(VerificationDocument::class)->latest();
    }

    /** PAN and payout details of a freelancer partner. */
    public function partnerProfile(): HasOne
    {
        return $this->hasOne(PartnerProfile::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_user_id')->withTrashed();
    }

    /** Hosts this person brought in. */
    public function hostReferrals(): HasMany
    {
        return $this->hasMany(HostReferral::class, 'referrer_id');
    }

    public function rewardEntries(): HasMany
    {
        return $this->hasMany(RewardLedgerEntry::class);
    }

    // ── Role helpers ─────────────────────────────────────────────────────────

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isHost(): bool
    {
        return $this->role === UserRole::Host;
    }

    public function isPartner(): bool
    {
        return $this->role === UserRole::Partner;
    }

    /** Support agents can read; auditors moderate; only super admins move money. */
    public function adminRole(): AdminRole
    {
        return $this->admin_role ?? AdminRole::SuperAdmin; // pre-existing admins keep full access
    }

    public function canMoveMoney(): bool
    {
        return $this->isAdmin() && $this->adminRole()->canMoveMoney();
    }

    public function canModerate(): bool
    {
        return $this->isAdmin() && $this->adminRole()->canModerate();
    }

    public function canManageUsers(): bool
    {
        return $this->isAdmin() && $this->adminRole()->canManageUsers();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null || ! $this->is_active;
    }

    /** Filament panel gate: only active admins reach /admin. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && $this->is_active;
    }

    /** Which optional emails this person wants, with sensible defaults. */
    public function wants(string $key): bool
    {
        return (bool) ($this->notification_preferences[$key] ?? true);
    }

    public function deviceTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /** Google and phone sign-ins linked to this account (via Firebase). */
    public function socialAccounts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Does this person take alerts on this channel (push, sms, whatsapp)?
     * Falls back to the site default until they have chosen.
     */
    /** Signed up by phone and has not given a real email yet. */
    public function needsEmail(): bool
    {
        return str_ends_with((string) $this->email, '@users.urbanbnb.invalid');
    }

    /** Can be reached on WhatsApp: a verified number, or one they gave and opted in with. */
    public function reachableOnWhatsApp(): bool
    {
        return (bool) $this->phone && ($this->is_phone_verified || $this->whatsapp_opt_in_at !== null)
            && $this->wantsChannel('whatsapp');
    }

    /**
     * Guest KYC: approved | pending | rejected | missing. Booking needs approved or
     * pending (submitted); an admin reviews pending ones in the Verification Queue.
     */
    public function guestKycState(): string
    {
        if ($this->is_identity_verified) {
            return 'approved';
        }
        $latest = $this->verificationDocuments()
            ->whereIn('type', array_merge(
                array_map(fn ($t) => $t->value, \App\Enums\VerificationDocumentType::guestIdTypes()),
                [\App\Enums\VerificationDocumentType::GovernmentId->value],
            ))
            ->latest('id')->first();

        return match ($latest?->status) {
            \App\Enums\VerificationStatus::Approved => 'approved',
            \App\Enums\VerificationStatus::Pending => 'pending',
            \App\Enums\VerificationStatus::Rejected => 'rejected',
            default => 'missing',
        };
    }

    public function hasSubmittedKyc(): bool
    {
        return in_array($this->guestKycState(), ['approved', 'pending'], true);
    }

    public function wantsChannel(string $channel): bool
    {
        return (bool) ($this->channel_preferences[$channel] ?? config("notify.defaults.{$channel}", false));
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar_path) : null;
    }

    public function initials(): string
    {
        return \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($this->name ?? '?', 0, 1));
    }

    /** Our wording and our sign-off, rather than Laravel's default template. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\VerifyEmail);
    }
}
