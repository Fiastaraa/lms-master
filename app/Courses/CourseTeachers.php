<?php

namespace App\Courses;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\User;
use App\Tenancy\TenantQuery;
use Illuminate\Validation\ValidationException;

final class CourseTeachers
{
    /**
     * @param  list<mixed>  $teacherIds
     */
    public function sync(Course $course, array $teacherIds): void
    {
        $ids = $this->ids($teacherIds);
        $tenantId = (int) $course->tenant_id;

        if (! $this->onlyTenantGurus($tenantId, $ids)) {
            throw ValidationException::withMessages([
                'teacher_ids' => 'Hanya guru di bimbel ini yang bisa ditugaskan.',
            ]);
        }

        $existing = TenantQuery::forTenant(CourseTeacher::class, $tenantId)
            ->where('course_id', $course->id)
            ->get();

        foreach ($existing as $assignment) {
            if (! in_array((int) $assignment->user_id, $ids, true)) {
                $assignment->delete();
            }
        }

        $kept = $existing
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($ids as $id) {
            if (in_array($id, $kept, true)) {
                continue;
            }

            CourseTeacher::query()->create([
                'tenant_id' => $tenantId,
                'course_id' => $course->id,
                'user_id' => $id,
            ]);
        }
    }

    /**
     * @param  list<int>  $ids
     */
    public function onlyTenantGurus(int $tenantId, array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        $previous = getPermissionsTeamId();
        setPermissionsTeamId($tenantId);

        try {
            $matched = TenantQuery::forTenant(User::class, $tenantId)
                ->role(RoleName::Guru->value)
                ->whereIn('id', $ids)
                ->count();
        } finally {
            setPermissionsTeamId($previous);
        }

        return $matched === count($ids);
    }

    /**
     * @param  list<mixed>  $teacherIds
     * @return list<int>
     */
    public function ids(array $teacherIds): array
    {
        $ids = [];

        foreach ($teacherIds as $id) {
            if (is_int($id) && $id > 0) {
                $ids[] = $id;

                continue;
            }

            if (is_string($id) && preg_match('/\A[1-9][0-9]*\z/', $id) === 1) {
                $ids[] = (int) $id;

                continue;
            }

            throw ValidationException::withMessages([
                'teacher_ids' => 'Hanya guru di bimbel ini yang bisa ditugaskan.',
            ]);
        }

        return array_values(array_unique($ids));
    }
}
