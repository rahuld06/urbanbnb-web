<?php

declare(strict_types=1);

namespace App\Services\Referrals;

use RuntimeException;

/** Why a referral code was refused, worded for the person who typed it. */
final class ReferralException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
