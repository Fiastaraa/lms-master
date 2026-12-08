<?php

namespace App\Filament\App\Pages;

use App\Filament\Support\ChecksPermissions;
use App\Models\Tenant;
use Filament\Facades\Filament;
use Filament\Pages\Page;

class CurrentPlan extends Page
{
    use ChecksPermissions;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Paket';

    protected static ?string $title = 'Paket langganan';

    protected static ?string $slug = 'plan';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'filament.app.pages.current-plan';

    public static function canAccess(): bool
    {
        return static::allows('plan.view');
    }

    protected function getViewData(): array
    {
        $tenant = Filament::getTenant();

        return [
            'tenant' => $tenant instanceof Tenant ? $tenant->loadMissing('plan') : null,
        ];
    }
}
