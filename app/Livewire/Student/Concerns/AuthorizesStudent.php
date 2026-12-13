<?php

namespace App\Livewire\Student\Concerns;

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantAccess;

trait AuthorizesStudent
{
    protected function authorizeStudent(int $tenantId): User
    {
        $user = auth()->user();

        abort_unless(
            $user instanceof User
            && (int) $user->tenant_id === $tenantId
            && $user->roleName() === RoleName::Siswa
            && app(TenantAccess::class)->denialReasonFor($user) === null,
            403,
            'Halaman ini khusus untuk siswa.'
        );

        Tenant::query()->findOrFail($tenantId);

        return $user;
    }
}
