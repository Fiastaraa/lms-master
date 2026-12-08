<?php

namespace App\Filament\Support;

use App\Auth\PermissionTeam;
use App\Models\User;

trait ChecksPermissions
{
    protected static function allows(string $permission): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        if (getPermissionsTeamId() === null) {
            setPermissionsTeamId(PermissionTeam::idFor($user));
            $user->unsetRelation('roles');
            $user->unsetRelation('permissions');
        }

        return $user->can($permission);
    }
}
