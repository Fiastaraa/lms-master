<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Filament\Super\Resources\InvoiceResource;
use App\Filament\Super\Resources\PlanResource;
use App\Filament\Super\Resources\TenantResource;
use App\Filament\Super\Widgets\ExpiringTenantsWidget;
use App\Filament\Super\Widgets\PlatformOverviewWidget;
use App\Http\Middleware\SetPermissionTeam;
use App\Http\Middleware\UseAuthGuard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class SuperPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('super')
            ->path('super')
            ->authGuard('super')
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->brandName('LMS Master')
            ->topNavigation()
            ->colors([
                'primary' => Color::Blue,
            ])
            ->resources([
                TenantResource::class,
                PlanResource::class,
                InvoiceResource::class,
            ])
            ->pages([
                Pages\Dashboard::class,
            ])
            ->widgets([
                PlatformOverviewWidget::class,
                ExpiringTenantsWidget::class,
                Widgets\AccountWidget::class,
            ])
            ->renderHook(
                'panels::styles.after',
                fn (): string => view('filament.top-navigation')->render(),
            )
            ->renderHook(
                'panels::scripts.after',
                fn (): string => view('filament.top-navigation-script')->render(),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                UseAuthGuard::class.':super',
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->persistentMiddleware([
                UseAuthGuard::class.':super',
            ])
            ->authMiddleware([
                Authenticate::class,
                SetPermissionTeam::class,
            ], isPersistent: true);
    }
}
