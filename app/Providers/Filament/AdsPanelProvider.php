<?php

namespace App\Providers\Filament;

use App\Auth\EmailSignInCode;
use App\Filament\Ads\Pages\AdsDashboard;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetAdminLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The ads dashboard at /ads, separate from the content dashboard: its own sign-in page, navigation,
 * colours and screens. Only media buyers and the owner can enter (User::canAccessPanel). The same rules as
 * /admin apply: no public registration, rate-limited sign-in, a one-time e-mail code on every sign-in.
 */
class AdsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ads')
            ->path('ads')
            ->login()
            ->profile(isSimple: false)
            ->multiFactorAuthentication([EmailSignInCode::make()], isRequired: true)
            ->brandName('Ads Studio · Mohamed Abdo')
            ->favicon(asset('favicon.svg'))
            ->colors([
                'primary' => Color::hex('#2FB8BF'),
                'info' => Color::hex('#C15B46'),
                'gray' => Color::Zinc,
            ])
            ->darkMode(true)
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make(fn () => __('Campaigns')),
                NavigationGroup::make(fn () => __('Landing pages')),
                NavigationGroup::make(fn () => __('Leads')),
                NavigationGroup::make(fn () => __('Tracking')),
            ])
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => Blade::render('filament.locale-switch'))
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => '<style>@media (max-width: 640px) { .fi-fo-builder-item-header-label, .fi-fo-builder-item-header-label * { white-space: normal; overflow: visible; text-overflow: clip; } }</style>')
            ->discoverResources(in: app_path('Filament/Ads/Resources'), for: 'App\Filament\Ads\Resources')
            ->discoverPages(in: app_path('Filament/Ads/Pages'), for: 'App\Filament\Ads\Pages')
            ->pages([AdsDashboard::class])
            ->discoverWidgets(in: app_path('Filament/Ads/Widgets'), for: 'App\Filament\Ads\Widgets')
            ->middleware([
                SecurityHeaders::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SetAdminLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
