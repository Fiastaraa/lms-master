<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Courses\CourseVisibility;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\User;
use App\Tenancy\TenantQuery;

class CoursePolicy
{
    public function viewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'course.view')
            || ActorPermission::check($actor, 'course.view_assigned')
            || ActorPermission::check($actor, 'course.view_mentee')
            || ActorPermission::check($actor, 'course.view_enrolled');
    }

    public function view(User $actor, Course $course): bool
    {
        if (! $this->sameTenant($actor, $course)) {
            return false;
        }

        if (ActorPermission::check($actor, 'course.view')) {
            return true;
        }

        if (ActorPermission::check($actor, 'course.view_assigned')) {
            return $this->isAssignedTeacher($actor, $course);
        }

        if (ActorPermission::check($actor, 'course.view_enrolled')) {
            return CourseVisibility::studentCanView($course, $this->hasActiveEnrollment($actor, $course));
        }

        if (ActorPermission::check($actor, 'course.view_mentee')) {
            return $this->menteeIsEnrolled($actor, $course);
        }

        return false;
    }

    public function create(User $actor): bool
    {
        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'course.create');
    }

    public function update(User $actor, Course $course): bool
    {
        return $this->sameTenant($actor, $course)
            && ActorPermission::check($actor, 'course.update');
    }

    public function delete(User $actor, Course $course): bool
    {
        return $this->sameTenant($actor, $course)
            && ActorPermission::check($actor, 'course.delete');
    }

    private function sameTenant(User $actor, Course $course): bool
    {
        return $actor->tenant_id !== null
            && (int) $actor->tenant_id === (int) $course->tenant_id;
    }

    private function isAssignedTeacher(User $actor, Course $course): bool
    {
        return TenantQuery::forTenant(CourseTeacher::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('user_id', $actor->id)
            ->exists();
    }

    private function hasActiveEnrollment(User $actor, Course $course): bool
    {
        return TenantQuery::forTenant(Enrollment::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('student_id', $actor->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();
    }

    private function menteeIsEnrolled(User $actor, Course $course): bool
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
