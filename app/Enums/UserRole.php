<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Host = 'host';
    case Admin = 'admin';
    /** Freelancer who brings hosts in; see PartnerStatus. Guests are 'customer'. */
    case Partner = 'partner';

    /**
     * Sanctum token abilities granted at login.
     * Hosts can also book stays ("Switch to Hosting" in the design), so they
     * receive both scopes. Admins never receive API tokens: they use the
     * Filament panel on the session guard.
     *
     * @return list<string>
     */
    public function tokenAbilities(): array
    {
        return match ($this) {
            self::Customer => ['customer'],
            self::Host => ['customer', 'host'],
            self::Partner => ['customer', 'partner'],
            self::Admin => [],
        };
    }
}
