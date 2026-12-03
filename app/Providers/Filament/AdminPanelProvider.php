<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\AdminNavigation;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Written against the Filament 3 API (Livewire 3). */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('UrbanBNB')
            ->brandLogo(fn () => asset('urbanbnb-logo.png'))
            ->brandLogoHeight('2.1rem')
            ->favicon(asset('urbanbnb-icon-32.png'))
            ->colors([
                'primary' => Color::hex('#16C047'),
                'warning' => Color::hex('#F59E0B'),   // escrow amber
                'info' => Color::hex('#4F46E5'),      // governance indigo
                'danger' => Color::hex('#EF4444'),
            ])
            ->font('Inter')
            ->sidebarWidth('17.5rem')                 // 280px rail from DESIGN.md
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // A reminder on every admin page while the site is in testing.
            ->renderHook(
                \Filament\View\PanelsRenderHook::BODY_START,
                fn (): string => \App\Support\Settings::isTesting()
                    ? '<div style="background:#B4651F;color:#fff;padding:6px 16px;font-size:13px;font-weight:600;text-align:center">'
                        .'Testing mode — the public site shows a banner saying nothing here is real.</div>'
                    : '',
            )
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->navigationGroups(AdminNavigation::groups())
            ->sidebarCollapsibleOnDesktop()   // also what lets groups and their items both have icons
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => AdminNavigation::accordionScript())
            ->maxContentWidth('full')
            ->databaseNotifications()
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
