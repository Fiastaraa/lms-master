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
        if ($actor->tenant_id === null || (int) $actor->tenant_id !== (int) $module->tenant_id) {
            return false;
        }

        $course = $this->course($module);

        return $course instanceof Course
            && (int) $course->tenant_id === (int) $module->tenant_id
            && $actor->can('view', $course);
    }

    public function create(User $actor, mixed $course = null): bool
    {
        if ($actor->tenant_id === null || ! ActorPermission::check($actor, 'module.create')) {
            return false;
        }

        if ($course instanceof Course) {
            return (int) $course->tenant_id === (int) $actor->tenant_id;
        }

        return true;
    }

    public function update(User $actor, Module $module): bool
    {
        return $this->canMutate($actor, $module, 'module.update');
    }

    public function delete(User $actor, Module $module): bool
    {
        return $this->canMutate($actor, $module, 'module.delete');
    }

    public function reorder(User $actor, mixed $parent = null): bool
    {
        if ($actor->tenant_id === null || ! ActorPermission::check($actor, 'module.update')) {
            return false;
        }

        if ($parent instanceof Course || $parent instanceof Module) {
            return (int) $parent->tenant_id === (int) $actor->tenant_id;
        }

        return true;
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
