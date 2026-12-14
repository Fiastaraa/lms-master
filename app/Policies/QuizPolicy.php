<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;
use App\Quizzes\QuizAccess;

class QuizPolicy
{
    public function __construct(private QuizAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canViewAny($actor);
    }

    public function view(User $actor, Quiz $quiz): bool
    {
        return $this->access->canView($actor, $quiz);
    }

    public function create(User $actor, mixed $module = null): bool
    {
        if ($module instanceof Module) {
            return $this->access->canCreate($actor, $module);
        }

        return $actor->tenant_id !== null
            && (ActorPermission::check($actor, 'quiz.create') || ActorPermission::check($actor, 'quiz.create_assigned'));
    }

    public function update(User $actor, Quiz $quiz): bool
    {
        return $this->access->canUpdate($actor, $quiz);
    }

    public function delete(User $actor, Quiz $quiz): bool
    {
        return $this->access->canDelete($actor, $quiz);
    }

    public function viewAttempts(User $actor, Quiz $quiz): bool
    {
        return $this->access->canViewAttempts($actor, $quiz);
    }
}
