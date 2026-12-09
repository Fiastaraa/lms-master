<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Materials\MaterialAccess;
use App\Models\Material;
use App\Models\Module;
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

    public function create(User $actor, mixed $module = null): bool
    {
        if ($module instanceof Module) {
            return $this->access->canCreate($actor, $module);
        }

        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'material.create');
    }

    public function update(User $actor, Material $material): bool
    {
        return $this->access->canUpdate($actor, $material);
    }

    public function delete(User $actor, Material $material): bool
    {
        return $this->access->canDelete($actor, $material);
    }

    public function reorder(User $actor, mixed $module = null): bool
    {
        if ($module instanceof Module) {
            return $this->access->canReorder($actor, $module);
        }

        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'material.update');
    }

    public function stream(User $actor, Material $material): bool
    {
        return $this->access->canStream($actor, $material);
    }
}
