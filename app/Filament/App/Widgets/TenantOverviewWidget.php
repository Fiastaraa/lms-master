<?php

namespace App\Filament\App\Widgets;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Dashboards\AdminMetrics;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan operasional tenant untuk Admin Tenant dan Kurikulum, terisolasi per tenant.
 */
class TenantOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User
            && $tenant instanceof Tenant
            && ActorPermission::check($user, 'dashboard.tenant');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Tenant) {
            return [];
        }

        $summary = app(AdminMetrics::class)->tenantSummary($tenant);
        $roles = $summary['roles'];

        $roleBreakdown = sprintf(
            'Siswa %d · Guru %d · Mentor %d · Kurikulum %d · Admin %d',
            $roles[RoleName::Siswa->value],
            $roles[RoleName::Guru->value],
            $roles[RoleName::Mentor->value],
            $roles[RoleName::Kurikulum->value],
            $roles[RoleName::AdminTenant->value],
        );

        return [
            Stat::make('Pengguna per peran', (string) $summary['users_total'])
                ->description($roleBreakdown)
                ->icon('heroicon-m-users')
                ->color('primary'),

            Stat::make('Kursus', (string) $summary['courses_total'])
                ->description("{$summary['courses_published']} terbit · {$summary['courses_draft']} draf")
                ->icon('heroicon-m-book-open')
                ->color('info'),

            Stat::make(
                'Pemakaian storage',
                AdminMetrics::formatStorageUsage($summary['storage_used_bytes'], $summary['storage_limit_bytes'])
            )
                ->description('PDF materi, sampul kursus, & logo')
                ->icon('heroicon-m-circle-stack')
                ->color('gray'),

            Stat::make('Siswa aktif 7 hari', (string) $summary['active_students_7d'])
                ->description("Kuota siswa: {$summary['student_quota_used']}/{$summary['student_quota_limit']}")
                ->icon('heroicon-m-sparkles')
                ->color('success'),
        ];
    }
}
