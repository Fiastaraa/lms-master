<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Authorization\RoleGrant;
use App\Authorization\RoleName;
use App\Models\MentorAssignment;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        foreach ([
            'user.admin_tenant.view',
            'user.staff.view',
            'user.student.view',
            'user.student.view_course',
            'user.student.view_mentee',
            'user.student.view_own',
        ] as $permission) {
            if (ActorPermission::check($actor, $permission)) {
                return true;
            }
        }

        return false;
    }

    public function view(User $actor, User $subject): bool
    {
        $role = $subject->roleName();

        if ($actor->is($subject) && $role === RoleName::Siswa && ActorPermission::check($actor, 'user.student.view_own')) {
            return $this->sameTenant($actor, $subject);
        }

        if ($role === RoleName::Siswa) {
            return $this->canViewStudent($actor, $subject);
        }

        $permission = match ($role) {
            RoleName::AdminTenant => 'user.admin_tenant.view',
            RoleName::Kurikulum, RoleName::Guru, RoleName::Mentor => 'user.staff.view',
            default => null,
        };

        if ($permission === null || ! ActorPermission::check($actor, $permission)) {
            return false;
        }

        if ($this->sameTenant($actor, $subject)) {
            return true;
        }

        return $actor->tenant_id === null && $role === RoleName::AdminTenant;
    }

    public function create(User $actor): bool
    {
        return ActorPermission::check($actor, 'user.staff.create')
            || ActorPermission::check($actor, 'user.student.create')
            || ActorPermission::check($actor, 'user.admin_tenant.create');
    }

    public function update(User $actor, User $subject): bool
    {
        if ($actor->is($subject) && $subject->roleName() === RoleName::Siswa && ActorPermission::check($actor, 'user.student.update_own')) {
            return $this->sameTenant($actor, $subject);
        }

        return $this->canMutate($actor, $subject, 'update');
    }

    public function delete(User $actor, User $subject): bool
    {
        return $this->canMutate($actor, $subject, 'delete');
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public function resetPassword(User $actor, User $subject): bool
    {
        return $this->update($actor, $subject);
    }

    private function canViewStudent(User $actor, User $subject): bool
    {
        if (! $this->sameTenant($actor, $subject)) {
            return false;
        }

        if (ActorPermission::check($actor, 'user.student.view')) {
            return true;
        }

        if (ActorPermission::check($actor, 'user.student.view_mentee') && $this->isMentee($actor, $subject)) {
            return true;
        }

        return false;
    }

    private function canMutate(User $actor, User $subject, string $ability): bool
    {
        if ($actor->is($subject) && $ability === 'delete') {
            return false;
        }

        $role = $subject->roleName();
        $permission = app(RoleGrant::class)->permission($role, $ability);

        if ($permission === null || ! ActorPermission::check($actor, $permission)) {
            return false;
        }

        if ($this->sameTenant($actor, $subject)) {
            return true;
        }

        return $actor->tenant_id === null && $role === RoleName::AdminTenant;
    }

    private function sameTenant(User $actor, User $subject): bool
    {
        return $actor->tenant_id !== null
            && $subject->tenant_id !== null
            && (int) $actor->tenant_id === (int) $subject->tenant_id;
    }

    private function isMentee(User $mentor, User $student): bool
    {
        return MentorAssignment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $mentor->tenant_id)
            ->where('mentor_id', $mentor->id)
            ->where('student_id', $student->id)
            ->exists();
    }
}
