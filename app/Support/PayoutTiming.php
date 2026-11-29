<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The words for when a host is paid, following the admin settings
 * ("Release the host's money counting from" and "Hold funds for"), so every
 * page, email and promise says the same thing as the release job does.
 */
final class PayoutTiming
{
    public static function hours(): int
    {
        return (int) Settings::get('release_delay_hours');
    }

    public static function fromCheckOut(): bool
    {
        return Settings::text('release_after') !== 'check_in';
    }

    /** "check-out" or "check-in" */
    public static function event(): string
    {
        return self::fromCheckOut() ? 'check-out' : 'check-in';
    }

    /** "24 hours after you check out" */
    public static function after(): string
    {
        return self::hours().' hours after you '.(self::fromCheckOut() ? 'check out' : 'check in');
    }

    /** "24 hours after check-out" */
    public static function afterShort(): string
    {
        return self::hours().' hours after '.self::event();
    }
}
