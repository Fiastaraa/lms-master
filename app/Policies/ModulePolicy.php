<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Models\Course;
use App\Models\Module;
use App\Models\User;
use App\Tenancy\TenantQuery;

class ModulePolicy
{
    public function viewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'module.view');
    }

    public function view(User $actor, Module $module): bool
    {
        $course = $this->course($module);

        return $course instanceof Course && $actor->can('view', $course);
    }

    public function create(User $actor): bool
    {
        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'module.create');
    }

    public function update(User $actor, Module $module): bool
    {
        return $this->canMutate($actor, $module, 'module.update');
    }

    public function delete(User $actor, Module $module): bool
    {
        return $this->canMutate($actor, $module, 'module.delete');
    }

    /**
     * Izin reorder tabel Filament. Tidak menerima record.
     */
    public function reorder(User $actor): bool
    {
        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'module.update');
    }

    private function canMutate(User $actor, Module $module, string $permission): bool
    {
        if ($actor->tenant_id === null || (int) $actor->tenant_id !== (int) $module->tenant_id) {
            return false;
        }

        if (! ActorPermission::check($actor, $permission)) {
            return false;
        }

        $course = $this->course($module);

        return $course instanceof Course
            && (int) $course->tenant_id === (int) $module->tenant_id;
    }

    private function course(Module $module): ?Course
    {
        $course = TenantQuery::findAny(Course::class, (int) $module->course_id);

        return $course instanceof Course ? $course : null;
    }
}
