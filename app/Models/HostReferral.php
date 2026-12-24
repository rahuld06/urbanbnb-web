<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReferralStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HostReferral extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ReferralStatus::class,
            'reward_amount' => 'decimal:2',
            'qualified_at' => 'datetime',
            'rewarded_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id')->withTrashed();
    }

    public function referredHost(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_host_id')->withTrashed();
    }

    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(RewardLedgerEntry::class);
    }
}
