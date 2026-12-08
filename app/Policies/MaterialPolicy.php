<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Materials\MaterialAccess;
use App\Models\Material;
use App\Models\User;

class MaterialPolicy
{
    public function __construct(private MaterialAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canViewAny($actor);
    }

    public function view(User $actor, Material $material): bool
    {
        return $this->access->canView($actor, $material);
    }

    public function create(User $actor): bool
    {
        return ActorPermission::check($actor, 'material.create')
            || ActorPermission::check($actor, 'material.create_assigned');
    }

    public function update(User $actor, Material $material): bool
    {
        return $this->access->canUpdate($actor, $material);
    }

    public function delete(User $actor, Material $material): bool
    {
        return $this->access->canDelete($actor, $material);
    }

    public function reorder(User $actor): bool
    {
        return ActorPermission::check($actor, 'material.update')
            || ActorPermission::check($actor, 'material.update_assigned');
    }
}
