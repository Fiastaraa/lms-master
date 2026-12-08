<?php

namespace App\Courses;

use App\Authorization\RoleName;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Tenancy\TenantQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CourseEnrollment
{
    public function enroll(User $actor, Course $course, User $student): Enrollment
    {
        if (! Gate::forUser($actor)->allows('create', Enrollment::class)) {
            throw ValidationException::withMessages([
                'student_ids' => 'Kamu tidak boleh mendaftarkan siswa ke kursus.',
            ]);
        }

        if ((int) $actor->tenant_id !== (int) $course->tenant_id) {
            throw ValidationException::withMessages([
                'course_id' => 'Kursus itu bukan milik bimbel ini.',
            ]);
        }

        $student = TenantQuery::findAny(User::class, (int) $student->id);

        if (! $student instanceof User || (int) $student->tenant_id !== (int) $course->tenant_id || $student->roleName() !== RoleName::Siswa) {
            throw ValidationException::withMessages([
                'student_ids' => 'Hanya siswa di bimbel ini yang bisa didaftarkan.',
            ]);
        }

        $existing = TenantQuery::forTenant(Enrollment::class, (int) $course->tenant_id)
            ->where('course_id', $course->id)
            ->where('student_id', $student->id)
            ->first();

        if ($existing instanceof Enrollment && $existing->isActive()) {
            throw ValidationException::withMessages([
                'student_ids' => $student->name.' sudah terdaftar di '.$course->title.'.',
            ]);
        }

        if ($existing instanceof Enrollment) {
            $existing->forceFill([
                'status' => EnrollmentStatus::Active,
                'enrolled_at' => now(),
            ])->save();

            return $existing;
        }

        return Enrollment::query()->create([
            'tenant_id' => $course->tenant_id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Active,
        ]);
    }

    /**
     * @param  list<int>  $studentIds
     * @param  list<int>  $courseIds
     * @return array{enrolled: int, messages: list<string>}
     */
    public function enrollMany(User $actor, array $studentIds, array $courseIds): array
    {
        $studentIds = array_values(array_unique(array_map(intval(...), $studentIds)));
        $courseIds = array_values(array_unique(array_map(intval(...), $courseIds)));
        $messages = [];
        $enrolled = 0;

        if ($actor->tenant_id === null) {
            throw ValidationException::withMessages([
                'student_ids' => 'Kamu tidak boleh mendaftarkan siswa ke kursus.',
            ]);
        }

        $courses = TenantQuery::forTenant(Course::class, (int) $actor->tenant_id)
            ->whereIn('id', $courseIds)
            ->get()
            ->keyBy(fn (Course $course): int => (int) $course->id);

        $students = TenantQuery::forTenant(User::class, (int) $actor->tenant_id)
            ->whereIn('id', $studentIds)
            ->get()
            ->keyBy(fn (User $student): int => (int) $student->id);

        foreach ($courseIds as $courseId) {
            $course = $courses->get($courseId);

            if (! $course instanceof Course) {
                $messages[] = 'Kursus tidak ditemukan di bimbel ini.';

                continue;
            }

            foreach ($studentIds as $studentId) {
                $student = $students->get($studentId);

                if (! $student instanceof User) {
                    $messages[] = 'Siswa tidak ditemukan di bimbel ini.';

                    continue;
                }

                try {
                    $this->enroll($actor, $course, $student);
                    $enrolled++;
                } catch (ValidationException $exception) {
                    $messages[] = (string) collect($exception->errors())->flatten()->first();
                }
            }
        }

        return [
            'enrolled' => $enrolled,
            'messages' => array_values(array_unique($messages)),
        ];
    }

    public function withdraw(User $actor, Enrollment $enrollment): void
    {
        if (! Gate::forUser($actor)->allows('delete', $enrollment)) {
            throw ValidationException::withMessages([
                'enrollment' => 'Kamu tidak boleh melepas pendaftaran ini.',
            ]);
        }

        if (! $enrollment->isActive()) {
            return;
        }

        $enrollment->forceFill([
            'status' => EnrollmentStatus::Withdrawn,
        ])->save();
    }
}
