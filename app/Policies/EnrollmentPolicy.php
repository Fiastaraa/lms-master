<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\User;
use App\Tenancy\TenantQuery;

class EnrollmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'enrollment.view')
            || ActorPermission::check($actor, 'enrollment.view_mentee')
            || ActorPermission::check($actor, 'enrollment.view_own');
    }

    public function view(User $actor, Enrollment $enrollment): bool
    {
        if (! $this->sameTenant($actor, $enrollment)) {
            return false;
        }

        if (ActorPermission::check($actor, 'enrollment.view')) {
            return true;
        }

        if (ActorPermission::check($actor, 'enrollment.view_own')) {
            return (int) $enrollment->student_id === (int) $actor->id;
        }

        if (ActorPermission::check($actor, 'enrollment.view_mentee')) {
            return $this->isMentee($actor, (int) $enrollment->student_id);
        }

        return false;
    }

    public function create(User $actor): bool
    {
        return $actor->tenant_id !== null
            && ActorPermission::check($actor, 'enrollment.create');
    }

    public function update(User $actor, Enrollment $enrollment): bool
    {
        return $this->sameTenant($actor, $enrollment)
            && ActorPermission::check($actor, 'enrollment.update');
    }

    public function delete(User $actor, Enrollment $enrollment): bool
    {
        return $this->sameTenant($actor, $enrollment)
            && ActorPermission::check($actor, 'enrollment.delete');
    }

    private function sameTenant(User $actor, Enrollment $enrollment): bool
    {
        return $actor->tenant_id !== null
            && (int) $actor->tenant_id === (int) $enrollment->tenant_id;
    }

    private function isMentee(User $mentor, int $studentId): bool
    {
        return TenantQuery::forTenant(MentorAssignment::class, (int) $mentor->tenant_id)
            ->where('mentor_id', $mentor->id)
            ->where('student_id', $studentId)
            ->exists();
    }
}
