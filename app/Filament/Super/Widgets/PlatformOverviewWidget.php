<?php

namespace App\Filament\Super\Widgets;

use App\Authorization\ActorPermission;
use App\Dashboards\AdminMetrics;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan metrik platform lintas bimbel (agregat tanpa isi materi tenant) untuk Super Admin.
 */
class PlatformOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ActorPermission::check($user, 'dashboard.platform');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $summary = app(AdminMetrics::class)->platformSummary();

        return [
            Stat::make('Tenant aktif', (string) $summary['active_tenants'])
                ->description("Dari {$summary['total_tenants']} total tenant")
                ->icon('heroicon-m-building-office-2')
                ->color('success'),

            Stat::make('Total siswa', (string) $summary['total_students'])
                ->description('Siswa aktif di seluruh bimbel')
                ->icon('heroicon-m-academic-cap')
                ->color('primary'),

            Stat::make('Jatuh tempo / tenggang', (string) $summary['attention_tenants_count'])
                ->description('Tenant berakhir / tenggang <= 7 hari')
                ->icon('heroicon-m-clock')
                ->color($summary['attention_tenants_count'] > 0 ? 'warning' : 'gray'),
        ];
    }
}
