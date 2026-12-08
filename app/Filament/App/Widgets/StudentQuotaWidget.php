<?php

namespace App\Filament\App\Widgets;

use App\Authorization\ActorPermission;
use App\Models\Tenant;
use App\Models\User;
use App\Quota\StudentQuota;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StudentQuotaWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User
            && $tenant instanceof Tenant
            && ActorPermission::check($user, 'user.student.view');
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

        $quota = app(StudentQuota::class);
        $used = $quota->used($tenant);
        $limit = $quota->limit($tenant);
        $near = $quota->isNearLimit($tenant);

        return [
            Stat::make('Kuota siswa', $used.'/'.$limit)
                ->description($near ? 'Kuota hampir penuh.' : 'Siswa aktif pada paket ini.')
                ->descriptionIcon($near ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-user-group')
                ->color($near ? 'warning' : 'success'),
        ];
    }
}
