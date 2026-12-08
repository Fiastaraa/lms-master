<?php

namespace App\Authorization;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Peran yang boleh diberikan mengikuti matriks PRD bagian 3.
 * Super admin tidak pernah dibuat dari panel tenant.
 */
class RoleGrant
{
    public function permission(?RoleName $role, string $ability): ?string
    {
        return match ($role) {
            RoleName::SuperAdmin, null => null,
            RoleName::AdminTenant => "user.admin_tenant.{$ability}",
            RoleName::Kurikulum, RoleName::Guru, RoleName::Mentor => "user.staff.{$ability}",
            RoleName::Siswa => "user.student.{$ability}",
        };
    }

    public function allows(User $actor, RoleName $role, string $ability): bool
    {
        $permission = $this->permission($role, $ability);

        if ($permission === null) {
            return false;
        }

        return ActorPermission::check($actor, $permission);
    }

    public function assert(User $actor, RoleName $role, string $ability): void
    {
        if ($role === RoleName::SuperAdmin) {
            throw ValidationException::withMessages([
                'role' => 'Admin tenant tidak boleh membuat super admin.',
            ]);
        }

        if ($this->allows($actor, $role, $ability)) {
            return;
        }

        throw ValidationException::withMessages([
            'role' => 'Kamu tidak boleh memberikan peran '.$role->label().'.',
        ]);
    }
}
