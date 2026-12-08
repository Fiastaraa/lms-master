<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Models\MentorAssignment;
use App\Models\User;

class MentorAssignmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'mentor_assignment.view')
            || ActorPermission::check($actor, 'mentor_assignment.view_own');
    }

    public function view(User $actor, MentorAssignment $assignment): bool
    {
        if (! $this->sameTenant($actor, $assignment)) {
            return false;
        }

        if (ActorPermission::check($actor, 'mentor_assignment.view')) {
            return true;
        }

        return ActorPermission::check($actor, 'mentor_assignment.view_own')
            && (int) $assignment->mentor_id === (int) $actor->id;
    }

    public function create(User $actor): bool
    {
        return ActorPermission::check($actor, 'mentor_assignment.create');
    }

    public function update(User $actor, MentorAssignment $assignment): bool
    {
        return $this->sameTenant($actor, $assignment)
            && ActorPermission::check($actor, 'mentor_assignment.update');
    }

    public function delete(User $actor, MentorAssignment $assignment): bool
    {
        return $this->sameTenant($actor, $assignment)
            && ActorPermission::check($actor, 'mentor_assignment.delete');
    }

    private function sameTenant(User $actor, MentorAssignment $assignment): bool
    {
        return $actor->tenant_id !== null
            && (int) $actor->tenant_id === (int) $assignment->tenant_id;
    }
}
