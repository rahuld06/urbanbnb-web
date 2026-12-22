<?php

declare(strict_types=1);

namespace App\Enums;

enum ReferralStatus: string
{
    /** Signed up; waiting for KYC approval and a first approved listing. */
    case Pending = 'pending';
    /** Both conditions met, but held for an admin because the referrer is suspended. */
    case Qualified = 'qualified';
    case Rewarded = 'rewarded';
    case Rejected = 'rejected';
}
