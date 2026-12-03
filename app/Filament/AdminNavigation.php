<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Navigation\NavigationGroup;

/**
 * The admin sidebar's groups, in the order a stay happens: people join, places
 * are listed, stays are booked, money moves, people talk, and settings last.
 * Each screen names its own group and position with these constants.
 */
final class AdminNavigation
{
    public const DASHBOARD = 'Dashboard & Analytics';

    public const PEOPLE = 'Users & Onboarding';

    public const PROPERTIES = 'Properties & Listings';

    public const BOOKINGS = 'Bookings & Reservations';

    public const FINANCE = 'Finance & Payouts';

    public const SUPPORT = 'Communication & Support';

    public const SETTINGS = 'Platform Settings';

    /** @return list<NavigationGroup> */
    public static function groups(): array
    {
        return array_map(
            fn (string $label, string $icon) => NavigationGroup::make($label)->icon($icon),
            [self::DASHBOARD, self::PEOPLE, self::PROPERTIES, self::BOOKINGS, self::FINANCE, self::SUPPORT, self::SETTINGS],
            ['heroicon-o-chart-bar-square', 'heroicon-o-users', 'heroicon-o-home-modern', 'heroicon-o-calendar-days',
                'heroicon-o-banknotes', 'heroicon-o-chat-bubble-left-right', 'heroicon-o-cog-6-tooth'],
        );
    }

    /**
     * Makes the sidebar an accordion: each page opens with only its own group
     * expanded. Filament keeps the closed groups in the browser, so set them
     * just before the sidebar draws. Other groups can still be opened by hand.
     */
    public static function accordionScript(): string
    {
        if (! auth()->user()?->isAdmin()) {
            return '';
        }

        $closed = [];
        foreach (filament()->getNavigation() as $group) {
            if (! $group->isActive()) {
                $closed[] = $group->getLabel();
            }
        }

        return '<script>try{localStorage.setItem("collapsedGroups",JSON.stringify('
            .json_encode($closed, JSON_HEX_TAG | JSON_HEX_AMP).'))}catch(e){}</script>';
    }
}
