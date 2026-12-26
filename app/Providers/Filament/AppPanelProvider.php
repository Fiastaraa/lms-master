<?php

namespace App\Providers\Filament;

use App\Filament\App\Pages\Branding;
use App\Filament\App\Pages\CurrentPlan;
use App\Filament\App\Pages\ImportStudents;
use App\Filament\App\Pages\Profile;
use App\Filament\App\Resources\CourseResource;
use App\Filament\App\Resources\InvoiceResource;
use App\Filament\App\Resources\UserResource;
use App\Filament\App\Widgets\MentorMenteeProgressWidget;
use App\Filament\App\Widgets\StudentQuotaWidget;
use App\Filament\App\Widgets\TeacherStudentProgressWidget;
use App\Filament\App\Widgets\TenantOverviewWidget;
use App\Http\Middleware\EnsureFilamentTenantAccess;
use App\Http\Middleware\SetPermissionTeam;
use App\Http\Middleware\UseAuthGuard;
use App\Models\Tenant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('admin')
            ->login(null)
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->tenantMenu(false)
            ->brandName(function (): string {
                $tenant = filament()->getTenant();

                return $tenant instanceof Tenant ? $tenant->name : 'LMS Master';
            })
            ->brandLogo(function (): ?Htmlable {
                $tenant = filament()->getTenant();

                if (! $tenant instanceof Tenant) {
                    return null;
                }

                return new HtmlString(
                    view('filament.app.tenant-brand')->render(),
                );
            })
            ->brandLogoHeight('2rem')
            ->topNavigation()
            ->colors([
                'primary' => Color::Blue,
            ])
            ->resources([
                CourseResource::class,
                UserResource::class,
                InvoiceResource::class,
            ])
            ->pages([
                Pages\Dashboard::class,
                CurrentPlan::class,
                Branding::class,
                Profile::class,
                ImportStudents::class,
            ])
            ->widgets([
                StudentQuotaWidget::class,
                TenantOverviewWidget::class,
                TeacherStudentProgressWidget::class,
                MentorMenteeProgressWidget::class,
                Widgets\AccountWidget::class,
            ])
            ->userMenuItems([
                'profile' => MenuItem::make()
                    ->label('Profil')
                    ->icon('heroicon-o-user-circle')
                    ->url(fn (): string => Profile::getUrl()),
                'logout' => MenuItem::make()
                    ->label('Keluar')
                    ->postAction(function (): string {
                        $tenant = filament()->getTenant();

                        return $tenant instanceof Tenant
                            ? route('tenant.logout', $tenant)
                            : route('filament.app.auth.logout');
                    }),
            ])
            ->renderHook(
                'panels::styles.after',
                fn (): string => view('filament.top-navigation')->render(),
            )
            ->renderHook(
                'panels::scripts.after',
                fn (): string => view('filament.top-navigation-script')->render(),
            )
            ->renderHook(
                'panels::body.start',
                fn (): string => view('filament.app.grace-banner')->render(),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                UseAuthGuard::class.':web',
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->persistentMiddleware([
                UseAuthGuard::class.':web',
            ])
            ->authMiddleware([
                Authenticate::class,
                SetPermissionTeam::class,
                EnsureFilamentTenantAccess::class,
            ], isPersistent: true)
            ->tenantMiddleware([
                EnsureFilamentTenantAccess::class,
            ], isPersistent: true);
    }
}
