<?php

declare(strict_types=1);

namespace App\Enums;

enum DisputeStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case ResolvedForHost = 'resolved_for_host';
    case ResolvedForGuest = 'resolved_for_guest';
    case Withdrawn = 'withdrawn';

    public function isOpen(): bool
    {
        return in_array($this, [self::Open, self::UnderReview], true);
    }
}
