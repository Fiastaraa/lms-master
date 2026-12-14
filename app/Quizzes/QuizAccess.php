<?php

namespace App\Quizzes;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Tenancy\TenantQuery;
use Illuminate\Database\Eloquent\Builder;

class QuizAccess
{
    public function canViewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'quiz.view')
            || ActorPermission::check($actor, 'quiz.view_assigned')
            || ActorPermission::check($actor, 'quiz.attempt_own');
    }

    public function canView(User $actor, Quiz $quiz): bool
    {
        $course = $this->courseOf($quiz);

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
        return $this->canWrite($actor, $module, 'quiz.create', 'quiz.create_assigned');
    }

    public function canUpdate(User $actor, Quiz $quiz): bool
    {
        $module = $this->moduleOf($quiz);

        return $module instanceof Module
            && $this->canWrite($actor, $module, 'quiz.update', 'quiz.update_assigned');
    }

    public function canDelete(User $actor, Quiz $quiz): bool
    {
        $module = $this->moduleOf($quiz);

        return $module instanceof Module
            && $this->canWrite($actor, $module, 'quiz.delete', 'quiz.delete_assigned');
    }

    public function canViewAttempts(User $actor, Quiz $quiz): bool
    {
        $course = $this->courseOf($quiz);

        if (! $course instanceof Course || ! $this->sameTenant($actor, (int) $course->tenant_id)) {
            return false;
        }

        if (ActorPermission::check($actor, 'quiz_attempt.view_all')) {
            return true;
        }

        if (ActorPermission::check($actor, 'quiz_attempt.view_course')) {
            return $this->assigned($actor, $course);
        }

        if (ActorPermission::check($actor, 'quiz_attempt.view_mentee')) {
            return $this->menteeEnrolled($actor, $course);
        }

        return ActorPermission::check($actor, 'quiz_attempt.view_own')
            && $course->status === CourseStatus::Published
            && $this->activeEnrollment($actor, $course);
    }

    /**
     * @return Builder<QuizAttempt>
     */
    public function attemptsQuery(User $actor, Quiz $quiz): Builder
    {
        $query = QuizAttempt::query()
            ->where('tenant_id', (int) $quiz->tenant_id)
            ->where('quiz_id', $quiz->id);

        if (! $this->canViewAttempts($actor, $quiz)) {
            return $query->whereRaw('0 = 1');
        }

        if ($actor->roleName() === RoleName::Mentor) {
            $menteeIds = TenantQuery::forTenant(MentorAssignment::class, (int) $actor->tenant_id)
                ->where('mentor_id', $actor->id)
                ->pluck('student_id');

            return $menteeIds->isEmpty()
                ? $query->whereRaw('0 = 1')
                : $query->whereIn('student_id', $menteeIds);
        }

        if ($actor->roleName() === RoleName::Siswa) {
            return $query->where('student_id', $actor->id);
        }

        return $query;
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

    private function courseOf(Quiz $quiz): ?Course
    {
        $module = $this->moduleOf($quiz);

        if (! $module instanceof Module) {
            return null;
        }

        $course = TenantQuery::findAny(Course::class, (int) $module->course_id);

        return $course instanceof Course ? $course : null;
    }

    private function moduleOf(Quiz $quiz): ?Module
    {
        $module = TenantQuery::findAny(Module::class, (int) $quiz->module_id);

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
