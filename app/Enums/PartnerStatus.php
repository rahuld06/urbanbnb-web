<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a freelancer partner stands. Only an approved partner's code works. */
enum PartnerStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Approval',
            self::Approved => 'Approved',
            self::Suspended => 'Suspended',
        };
    }
}
