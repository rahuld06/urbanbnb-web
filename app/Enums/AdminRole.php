<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an admin may do. Money movement is the line that matters:
 * a support agent can read everything and answer guests, but cannot
 * release, refund or reverse a payout.
 */
enum AdminRole: string
{
    case Support = 'support';
    case Auditor = 'auditor';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Support => 'Support agent',
            self::Auditor => 'Senior auditor',
            self::SuperAdmin => 'Super admin',
        };
    }

    public function canMoveMoney(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** Approve hosts and listings, resolve disputes. */
    public function canModerate(): bool
    {
        return $this !== self::Support;
    }

    /** Suspend accounts and change admin roles. */
    public function canManageUsers(): bool
    {
        return $this === self::SuperAdmin;
    }
}
