<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Support\Settings;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

/**
 * Switches the public site between testing and live.
 *
 * Testing puts a banner on every page telling visitors nothing here is real.
 * Going live only removes that banner: it does not touch payment keys, so
 * switching to live while still on Razorpay test keys would leave the site
 * looking real while taking fake money. The widget says so, plainly.
 */
class SiteModeWidget extends Widget
{
    protected static string $view = 'filament.widgets.site-mode';

    protected static ?int $sort = -1;      // above everything else

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public function isTesting(): bool
    {
        return Settings::isTesting();
    }

    /** True when the payment keys are test keys, whatever the site mode says. */
    public function onTestKeys(): bool
    {
        return str_starts_with((string) config('payments.razorpay.key_id'), 'rzp_test_');
    }

    public function setMode(string $mode): void
    {
        abort_unless(auth()->user()?->canManageUsers(), 403);
        abort_unless(in_array($mode, ['testing', 'live'], true), 422);

        Settings::set('site_mode', $mode, auth()->id());

        Notification::make()
            ->title($mode === 'live' ? 'The site is now live' : 'Testing banner is back on')
            ->body($mode === 'live'
                ? 'The testing banner is gone. Visitors will treat this as a real service.'
                : 'Every page now says this is a test and nothing is real.')
            ->success()
            ->send();
    }
}
