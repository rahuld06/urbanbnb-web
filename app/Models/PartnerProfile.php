<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A freelancer partner's PAN and payout account. Never shown in full except to an admin paying them. */
class PartnerProfile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['pan_encrypted', 'bank_account_number_encrypted', 'vpa_encrypted'];

    protected function casts(): array
    {
        return [
            'pan_encrypted' => 'encrypted',
            'bank_account_number_encrypted' => 'encrypted',
            'vpa_encrypted' => 'encrypted',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** "Bank ••4401" or "UPI na***@okicici". */
    public function payoutLabel(): ?string
    {
        return match ($this->payout_method) {
            'bank_account' => 'Bank ••'.$this->bank_account_last4,
            'vpa' => 'UPI '.$this->vpa_masked,
            default => null,
        };
    }

    /** @return array<string, string> in full, for the admin making the transfer; callers log the look */
    public function transferDetails(): array
    {
        return match ($this->payout_method) {
            'bank_account' => ['Account holder' => (string) $this->account_holder,
                'Account number' => (string) $this->bank_account_number_encrypted, 'IFSC' => (string) $this->bank_ifsc],
            'vpa' => ['Pay to' => (string) $this->account_holder, 'UPI ID' => (string) $this->vpa_encrypted],
            default => [],
        };
    }
}
