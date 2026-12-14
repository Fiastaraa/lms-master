<?php

namespace App\Learning;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Menghitung progres belajar siswa per kursus (materi selesai + kuis lulus / total materi + kuis)
 * serta mencatat penyelesaian materi secara idempoten.
 */
final class CourseProgress
{
    /**
     * Menandai satu materi telah selesai oleh siswa secara idempoten.
     */
    public function markMaterialCompleted(User $student, Material $material): MaterialCompletion
    {
        if ($student->roleName() !== RoleName::Siswa || ! Gate::forUser($student)->allows('view', $material)) {
            throw new AuthorizationException('Siswa tidak berhak menandai materi ini.');
        }

        return MaterialCompletion::query()->firstOrCreate(
            [
                'material_id' => $material->id,
                'student_id' => $student->id,
            ],
            [
                'tenant_id' => $material->tenant_id,
                'completed_at' => now(),
            ],
        );
    }

    /**
     * Ringkasan progres detail untuk satu kursus pada halaman belajar.
     *
     * @return array{
     *     total_items: int,
     *     completed_items: int,
     *     materials_total: int,
     *     materials_completed: int,
     *     quizzes_total: int,
     *     quizzes_passed: int,
     *     percentage: int,
     *     completed_material_ids: list<int>,
     *     passed_quiz_ids: list<int>,
     * }
     */
    public function summary(User $student, Course $course): array
    {
        $moduleIds = Module::query()
            ->where('tenant_id', $course->tenant_id)
            ->where('course_id', $course->id)
            ->pluck('id');

        if ($moduleIds->isEmpty()) {
            return $this->emptySummary();
        }

        $materialIds = Material::query()
            ->where('tenant_id', $course->tenant_id)
            ->whereIn('module_id', $moduleIds)
            ->pluck('id');

        $quizIds = Quiz::query()
            ->where('tenant_id', $course->tenant_id)
            ->whereIn('module_id', $moduleIds)
            ->pluck('id');

        $completedMaterialIds = $materialIds->isEmpty()
            ? []
            : MaterialCompletion::query()
                ->where('tenant_id', $course->tenant_id)
                ->where('student_id', $student->id)
                ->whereIn('material_id', $materialIds)
                ->pluck('material_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

        $passedQuizIds = $quizIds->isEmpty()
            ? []
            : QuizAttempt::query()
                ->where('tenant_id', $course->tenant_id)
                ->where('student_id', $student->id)
                ->where('passed', true)
                ->whereIn('quiz_id', $quizIds)
                ->distinct()
                ->pluck('quiz_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

        $materialsTotal = $materialIds->count();
        $quizzesTotal = $quizIds->count();
        $materialsCompleted = count($completedMaterialIds);
        $quizzesPassed = count($passedQuizIds);
        $totalItems = $materialsTotal + $quizzesTotal;
        $completedItems = $materialsCompleted + $quizzesPassed;

        return [
            'total_items' => $totalItems,
            'completed_items' => $completedItems,
            'materials_total' => $materialsTotal,
            'materials_completed' => $materialsCompleted,
            'quizzes_total' => $quizzesTotal,
            'quizzes_passed' => $quizzesPassed,
            'percentage' => self::calculatePercentage($completedItems, $totalItems),
            'completed_material_ids' => $completedMaterialIds,
            'passed_quiz_ids' => $passedQuizIds,
        ];
    }

    /**
     * Menghitung persentase progres untuk sekumpulan kursus sekaligus agar bebas N+1.
     *
     * @param  Collection<int, Course>  $courses
     * @return array<int, int>
     */
    public function percentagesForCourses(User $student, Collection $courses): array
    {
        if ($courses->isEmpty()) {
            return [];
        }

        $courseIds = $courses->pluck('id')->all();
        $tenantId = (int) $student->tenant_id;

        $modules = Module::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('course_id', $courseIds)
            ->get(['id', 'course_id']);

        $moduleToCourse = [];
        foreach ($modules as $module) {
            $moduleToCourse[(int) $module->id] = (int) $module->course_id;
        }

        $percentages = array_fill_keys(array_map('intval', $courseIds), 0);

        if ($moduleToCourse === []) {
            return $percentages;
        }

        $moduleIds = array_keys($moduleToCourse);

        $materials = Material::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_id', $moduleIds)
            ->get(['id', 'module_id']);

        $quizzes = Quiz::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_id', $moduleIds)
            ->get(['id', 'module_id']);

        $completedSet = $materials->isEmpty()
            ? []
            : array_flip(
                MaterialCompletion::query()
                    ->where('tenant_id', $tenantId)
                    ->where('student_id', $student->id)
                    ->whereIn('material_id', $materials->pluck('id'))
                    ->pluck('material_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all()
            );

        $passedSet = $quizzes->isEmpty()
            ? []
            : array_flip(
                QuizAttempt::query()
                    ->where('tenant_id', $tenantId)
                    ->where('student_id', $student->id)
                    ->where('passed', true)
                    ->whereIn('quiz_id', $quizzes->pluck('id'))
                    ->distinct()
                    ->pluck('quiz_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all()
            );

        $totals = array_fill_keys(array_map('intval', $courseIds), 0);
        $dones = array_fill_keys(array_map('intval', $courseIds), 0);

        foreach ($materials as $material) {
            $courseId = $moduleToCourse[(int) $material->module_id] ?? null;
            if ($courseId === null) {
                continue;
            }
            $totals[$courseId]++;
            if (isset($completedSet[(int) $material->id])) {
                $dones[$courseId]++;
            }
        }

        foreach ($quizzes as $quiz) {
            $courseId = $moduleToCourse[(int) $quiz->module_id] ?? null;
            if ($courseId === null) {
                continue;
            }
            $totals[$courseId]++;
            if (isset($passedSet[(int) $quiz->id])) {
                $dones[$courseId]++;
            }
        }

        foreach ($percentages as $courseId => $_) {
            $percentages[$courseId] = self::calculatePercentage($dones[$courseId], $totals[$courseId]);
        }

        return $percentages;
    }

    /**
     * Progres per kursus dan rata-rata untuk koleksi yang sama (satu sumber, selaras dengan query tampilan).
     *
     * @param  Collection<int, Course>  $courses
     * @return array{percentages: array<int, int>, average: int}
     */
    public function progressSummaryForVisibleCourses(User $student, Collection $courses): array
    {
        $percentages = $this->percentagesForCourses($student, $courses);

        return [
            'percentages' => $percentages,
            'average' => $this->averageForVisibleCourses($courses, $percentages),
        ];
    }

    /**
     * Rata-rata progres untuk kursus yang ditampilkan. Hanya id dalam {@see $courses}
     * yang dijumlahkan; entry progres lain di {@see $percentagesByCourseId} diabaikan.
     *
     * @param  Collection<int, Course>  $courses
     * @param  array<int, int>  $percentagesByCourseId
     */
    public function averageForVisibleCourses(Collection $courses, array $percentagesByCourseId): int
    {
        $count = $courses->count();
        if ($count === 0) {
            return 0;
        }

        $total = 0;
        foreach ($courses as $course) {
            $total += $percentagesByCourseId[(int) $course->id] ?? 0;
        }

        return (int) round($total / $count);
    }

    private static function calculatePercentage(int $completed, int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return min(100, max(0, (int) round(($completed / $total) * 100)));
    }

    /**
     * @return array{
     *     total_items: int,
     *     completed_items: int,
     *     materials_total: int,
     *     materials_completed: int,
     *     quizzes_total: int,
     *     quizzes_passed: int,
     *     percentage: int,
     *     completed_material_ids: list<int>,
     *     passed_quiz_ids: list<int>,
     * }
     */
    private function emptySummary(): array
    {
        return [
            'total_items' => 0,
            'completed_items' => 0,
            'materials_total' => 0,
            'materials_completed' => 0,
            'quizzes_total' => 0,
            'quizzes_passed' => 0,
            'percentage' => 0,
            'completed_material_ids' => [],
            'passed_quiz_ids' => [],
        ];
    }
}
