<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;

class TenantDestination
{
    public function opensStaffPanel(User $user): bool
    {
        return $user->canAccessPanel(Filament::getPanel('app'));
    }

    public function urlFor(User $user, Tenant $tenant): string
    {
        if ($this->opensStaffPanel($user)) {
            return $this->panelUrl($tenant);
        }

        return route('tenant.home', $tenant);
    }

    public function panelUrl(Tenant $tenant): string
    {
        return route('filament.app.pages.dashboard', ['tenant' => $tenant]);
    }
}
