<?php

namespace App\Authorization;

use App\Auth\PermissionTeam;
use App\Models\User;

class ActorPermission
{
    public static function check(User $actor, string $permission): bool
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId(PermissionTeam::idFor($actor));
        $actor->unsetRelation('roles');
        $actor->unsetRelation('permissions');

        try {
            return $actor->can($permission);
        } finally {
            setPermissionsTeamId($previous);
            $actor->unsetRelation('roles');
            $actor->unsetRelation('permissions');
        }
    }
}
