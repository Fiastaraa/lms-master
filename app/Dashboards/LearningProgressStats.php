<?php

namespace App\Dashboards;

use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Menghitung progres belajar dan nilai kuis terakhir secara batch untuk dashboard Siswa, Guru, dan Mentor.
 */
final class LearningProgressStats
{
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<int, array{percentage: int, completed_items: int, total_items: int}>
     */
    public function progressForEnrollments(int $tenantId, Collection $enrollments): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $courseIds = $enrollments->pluck('course_id')->unique()->values()->all();
        $studentIds = $enrollments->pluck('student_id')->unique()->values()->all();

        $modules = Module::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('course_id', $courseIds)
            ->get(['id', 'course_id']);

        $moduleToCourse = [];
        foreach ($modules as $module) {
            $moduleToCourse[(int) $module->id] = (int) $module->course_id;
        }

        $courseMaterials = [];
        $courseQuizzes = [];

        if ($moduleToCourse !== []) {
            $moduleIds = array_keys($moduleToCourse);

            foreach (Material::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('module_id', $moduleIds)
                ->get(['id', 'module_id']) as $material) {
                $courseId = $moduleToCourse[(int) $material->module_id] ?? null;
                if ($courseId !== null) {
                    $courseMaterials[$courseId][] = (int) $material->id;
                }
            }

            foreach (Quiz::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('module_id', $moduleIds)
                ->get(['id', 'module_id']) as $quiz) {
                $courseId = $moduleToCourse[(int) $quiz->module_id] ?? null;
                if ($courseId !== null) {
                    $courseQuizzes[$courseId][] = (int) $quiz->id;
                }
            }
        }

        $allMaterialIds = array_values(array_unique(array_merge(...array_values($courseMaterials) ?: [[]])));
        $allQuizIds = array_values(array_unique(array_merge(...array_values($courseQuizzes) ?: [[]])));

        $completedMaterialsByStudent = [];
        if ($allMaterialIds !== []) {
            foreach (MaterialCompletion::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('student_id', $studentIds)
                ->whereIn('material_id', $allMaterialIds)
                ->get(['student_id', 'material_id']) as $completion) {
                $completedMaterialsByStudent[(int) $completion->student_id][(int) $completion->material_id] = true;
            }
        }

        $passedQuizzesByStudent = [];
        if ($allQuizIds !== []) {
            foreach (QuizAttempt::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('student_id', $studentIds)
                ->whereIn('quiz_id', $allQuizIds)
                ->where('passed', true)
                ->get(['student_id', 'quiz_id']) as $attempt) {
                $passedQuizzesByStudent[(int) $attempt->student_id][(int) $attempt->quiz_id] = true;
            }
        }

        $results = [];

        foreach ($enrollments as $enrollment) {
            $courseId = (int) $enrollment->course_id;
            $studentId = (int) $enrollment->student_id;

            $matIds = $courseMaterials[$courseId] ?? [];
            $quizIds = $courseQuizzes[$courseId] ?? [];
            $totalItems = count($matIds) + count($quizIds);

            $doneCount = 0;
            foreach ($matIds as $matId) {
                if (isset($completedMaterialsByStudent[$studentId][$matId])) {
                    $doneCount++;
                }
            }
            foreach ($quizIds as $quizId) {
                if (isset($passedQuizzesByStudent[$studentId][$quizId])) {
                    $doneCount++;
                }
            }

            $percentage = $totalItems > 0
                ? min(100, max(0, (int) round(($doneCount / $totalItems) * 100)))
                : 0;

            $results[(int) $enrollment->id] = [
                'percentage' => $percentage,
                'completed_items' => $doneCount,
                'total_items' => $totalItems,
            ];
        }

        return $results;
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<int, array{quiz_title: string, score: int, passed: bool}>
     */
    public function latestQuizzesForEnrollments(int $tenantId, Collection $enrollments): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $courseIds = $enrollments->pluck('course_id')->unique()->values()->all();
        $studentIds = $enrollments->pluck('student_id')->unique()->values()->all();

        $modules = Module::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('course_id', $courseIds)
            ->get(['id', 'course_id']);

        if ($modules->isEmpty()) {
            return [];
        }

        $moduleToCourse = [];
        foreach ($modules as $module) {
            $moduleToCourse[(int) $module->id] = (int) $module->course_id;
        }

        $quizzes = Quiz::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_id', array_keys($moduleToCourse))
            ->get(['id', 'module_id', 'title']);

        if ($quizzes->isEmpty()) {
            return [];
        }

        $quizMeta = [];
        foreach ($quizzes as $quiz) {
            $courseId = $moduleToCourse[(int) $quiz->module_id] ?? null;
            if ($courseId !== null) {
                $quizMeta[(int) $quiz->id] = [
                    'course_id' => $courseId,
                    'title' => $quiz->title,
                ];
            }
        }

        if ($quizMeta === []) {
            return [];
        }

        $attempts = QuizAttempt::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('student_id', $studentIds)
            ->whereIn('quiz_id', array_keys($quizMeta))
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get(['quiz_id', 'student_id', 'score', 'passed']);

        $latestByPair = [];
        foreach ($attempts as $attempt) {
            $meta = $quizMeta[(int) $attempt->quiz_id] ?? null;
            if ($meta === null) {
                continue;
            }

            $pairKey = $meta['course_id'].':'.(int) $attempt->student_id;
            if (isset($latestByPair[$pairKey])) {
                continue;
            }

            $latestByPair[$pairKey] = [
                'quiz_title' => $meta['title'],
                'score' => (int) ($attempt->score ?? 0),
                'passed' => (bool) $attempt->passed,
            ];
        }

        $results = [];
        foreach ($enrollments as $enrollment) {
            $pairKey = (int) $enrollment->course_id.':'.(int) $enrollment->student_id;
            if (isset($latestByPair[$pairKey])) {
                $results[(int) $enrollment->id] = $latestByPair[$pairKey];
            }
        }

        return $results;
    }

    /**
     * @param  list<int>  $courseIds
     * @return array{quiz_title: string, course_title: string, score: int, passed: bool, submitted_at: CarbonInterface}|null
     */
    public function latestQuizForStudent(int $tenantId, int $studentId, array $courseIds): ?array
    {
        if ($courseIds === []) {
            return null;
        }

        $modules = Module::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('course_id', $courseIds)
            ->with('course:id,title')
            ->get(['id', 'course_id']);

        if ($modules->isEmpty()) {
            return null;
        }

        $courseTitlesByModule = [];
        foreach ($modules as $module) {
            $courseTitlesByModule[(int) $module->id] = $module->course?->title ?? '';
        }

        $quizzes = Quiz::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_id', array_keys($courseTitlesByModule))
            ->get(['id', 'module_id', 'title'])
            ->keyBy('id');

        if ($quizzes->isEmpty()) {
            return null;
        }

        $attempt = QuizAttempt::query()
            ->where('tenant_id', $tenantId)
            ->where('student_id', $studentId)
            ->whereIn('quiz_id', $quizzes->keys()->all())
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->first(['quiz_id', 'score', 'passed', 'submitted_at']);

        if (! $attempt instanceof QuizAttempt || $attempt->submitted_at === null) {
            return null;
        }

        $quiz = $quizzes->get((int) $attempt->quiz_id);
        if (! $quiz instanceof Quiz) {
            return null;
        }

        return [
            'quiz_title' => $quiz->title,
            'course_title' => $courseTitlesByModule[(int) $quiz->module_id] ?? '',
            'score' => (int) ($attempt->score ?? 0),
            'passed' => (bool) $attempt->passed,
            'submitted_at' => $attempt->submitted_at,
        ];
    }

    /**
     * @param  list<int>  $courseIds
     * @return array<int, array{quiz_title: string, score: int, passed: bool}>
     */
    public function latestQuizzesByCourseForStudent(int $tenantId, int $studentId, array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        $modules = Module::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('course_id', $courseIds)
            ->get(['id', 'course_id']);

        if ($modules->isEmpty()) {
            return [];
        }

        $moduleToCourse = [];
        foreach ($modules as $module) {
            $moduleToCourse[(int) $module->id] = (int) $module->course_id;
        }

        $quizzes = Quiz::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_id', array_keys($moduleToCourse))
            ->get(['id', 'module_id', 'title']);

        if ($quizzes->isEmpty()) {
            return [];
        }

        $quizMeta = [];
        foreach ($quizzes as $quiz) {
            $courseId = $moduleToCourse[(int) $quiz->module_id] ?? null;
            if ($courseId !== null) {
                $quizMeta[(int) $quiz->id] = [
                    'course_id' => $courseId,
                    'title' => $quiz->title,
                ];
            }
        }

        $attempts = QuizAttempt::query()
            ->where('tenant_id', $tenantId)
            ->where('student_id', $studentId)
            ->whereIn('quiz_id', array_keys($quizMeta))
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get(['quiz_id', 'score', 'passed']);

        $byCourse = [];
        foreach ($attempts as $attempt) {
            $meta = $quizMeta[(int) $attempt->quiz_id] ?? null;
            if ($meta === null || isset($byCourse[$meta['course_id']])) {
                continue;
            }

            $byCourse[$meta['course_id']] = [
                'quiz_title' => $meta['title'],
                'score' => (int) ($attempt->score ?? 0),
                'passed' => (bool) $attempt->passed,
            ];
        }

        return $byCourse;
    }
}
