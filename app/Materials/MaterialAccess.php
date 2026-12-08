<?php

namespace App\Materials;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\User;
use App\Tenancy\TenantQuery;

class MaterialAccess
{
    public function canViewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'material.view')
            || ActorPermission::check($actor, 'material.view_assigned')
            || ActorPermission::check($actor, 'material.view_enrolled');
    }

    public function canView(User $actor, Material $material): bool
    {
        $course = $this->courseOf($material);

        if (! $course instanceof Course || ! $this->sameTenant($actor, (int) $course->tenant_id)) {
            return false;
        }

        if (! $this->canViewAny($actor)) {
            return false;
        }

        if ($actor->roleName() === RoleName::Siswa) {
            return $course->status === CourseStatus::Published
                && $this->activeEnrollment($actor, $course);
        }

        if ($actor->roleName() === RoleName::Guru) {
            return $this->assigned($actor, $course);
        }

        if ($actor->roleName() === RoleName::Mentor) {
            return $this->menteeEnrolled($actor, $course);
        }

        return $actor->roleName() === RoleName::AdminTenant
            || $actor->roleName() === RoleName::Kurikulum;
    }

    public function canCreate(User $actor, Module $module): bool
    {
        return $this->canWrite($actor, $module, 'material.create', 'material.create_assigned');
    }

    public function canUpdate(User $actor, Material $material): bool
    {
        $module = $this->moduleOf($material);

        return $module instanceof Module
            && $this->canWrite($actor, $module, 'material.update', 'material.update_assigned');
    }

    public function canDelete(User $actor, Material $material): bool
    {
        $module = $this->moduleOf($material);

        return $module instanceof Module
            && $this->canWrite($actor, $module, 'material.delete', 'material.delete_assigned');
    }

    public function canReorder(User $actor, Module $module): bool
    {
        return $this->canWrite($actor, $module, 'material.update', 'material.update_assigned');
    }

    public function canStream(User $actor, Material $material): bool
    {
        return $material->type === MaterialType::Pdf && $this->canView($actor, $material);
    }

    private function canWrite(User $actor, Module $module, string $tenantPermission, string $assignedPermission): bool
    {
        $course = TenantQuery::findAny(Course::class, (int) $module->course_id);

        if (! $course instanceof Course || ! $this->sameTenant($actor, (int) $course->tenant_id) || (int) $module->tenant_id !== (int) $course->tenant_id) {
            return false;
        }

        if (ActorPermission::check($actor, $tenantPermission)) {
            return $actor->roleName() === RoleName::AdminTenant;
        }

        return ActorPermission::check($actor, $assignedPermission) && $this->assigned($actor, $course);
    }

    private function courseOf(Material $material): ?Course
    {
        $module = $this->moduleOf($material);

        if (! $module instanceof Module) {
            return null;
        }

        $course = TenantQuery::findAny(Course::class, (int) $module->course_id);

        return $course instanceof Course ? $course : null;
    }

    private function moduleOf(Material $material): ?Module
    {
        $module = TenantQuery::findAny(Module::class, (int) $material->module_id);

        return $module instanceof Module ? $module : null;
    }

    private function sameTenant(User $actor, int $tenantId): bool
    {
        return $actor->tenant_id !== null && (int) $actor->tenant_id === $tenantId;
    }

    private function assigned(User $actor, Course $course): bool
    {
        return TenantQuery::forTenant(CourseTeacher::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('user_id', $actor->id)
            ->exists();
    }

    private function activeEnrollment(User $actor, Course $course): bool
    {
        return TenantQuery::forTenant(Enrollment::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('student_id', $actor->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();
    }

    private function menteeEnrolled(User $actor, Course $course): bool
    {
        $menteeIds = TenantQuery::forTenant(MentorAssignment::class, (int) $actor->tenant_id)
            ->where('mentor_id', $actor->id)
            ->pluck('student_id');

        if ($menteeIds->isEmpty()) {
            return false;
        }

        return TenantQuery::forTenant(Enrollment::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->whereIn('student_id', $menteeIds)
            ->exists();
    }
}
