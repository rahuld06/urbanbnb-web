<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Navigation\NavigationItem;

/**
 * Extra sidebar links that open one tab of a resource's list. They are
 * registered with the resource, so the same permission check covers them.
 */
trait HasTabShortcuts
{
    /** @return array<string, array{label: string, group: string, icon: string, sort: int}> keyed by tab */
    abstract protected static function tabShortcuts(): array;

    public static function getNavigationItems(): array
    {
        $shortcuts = static::tabShortcuts();
        $here = fn (): bool => request()->routeIs(static::getRouteBaseName().'.*');
        $tab = fn (): string => (string) request()->query('activeTab');

        $items = parent::getNavigationItems();
        $items[0]->isActiveWhen(fn () => $here() && ! isset($shortcuts[$tab()]));

        foreach ($shortcuts as $key => $s) {
            $items[] = NavigationItem::make($s['label'])
                ->group($s['group'])
                ->icon($s['icon'])
                ->sort($s['sort'])
                ->url(static::getUrl('index', ['activeTab' => $key]))
                ->isActiveWhen(fn () => $here() && $tab() === $key);
        }

        return $items;
    }
}
