<?php

namespace App\Auth;

use App\Models\User;

class PermissionTeam
{
    /**
     * Pivot spatie (model_has_roles.tenant_id) masuk primary key, jadi tidak boleh NULL.
     * Super admin tidak punya tenant. Penugasan role-nya memakai id ini.
     * Bukan id tenant: autoincrement tenant mulai dari 1.
     */
    public const PLATFORM = 0;

    public static function idFor(User $user): int
    {
        return $user->tenant_id === null ? self::PLATFORM : (int) $user->tenant_id;
    }
}
