<?php

namespace App\Livewire\Student;

use App\Dashboards\LearningProgressStats;
use App\Learning\CourseProgress;
use App\Livewire\Student\Concerns\AuthorizesStudent;
use App\Models\Course;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Menampilkan daftar kursus berstatus published yang sedang diikuti siswa.
 */
class MyCourses extends Component
{
    use AuthorizesStudent;

    public int $tenantId;

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
        $this->authorizeStudent($this->tenantId);
    }

    public function render(): View
    {
        $student = $this->authorizeStudent($this->tenantId);
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $courses = Course::query()
            ->visibleTo($student)
            ->with(['teachers:id,name'])
            ->withCount(['modules', 'materials'])
            ->orderBy('title')
            ->get();

        $progressSummary = app(CourseProgress::class)->progressSummaryForVisibleCourses($student, $courses);
        $progressByCourse = $progressSummary['percentages'];
        $averageProgress = $progressSummary['average'];
        $courseIds = $courses->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();

        $quizStats = app(LearningProgressStats::class);
        $latestQuiz = $quizStats->latestQuizForStudent((int) $tenant->id, (int) $student->id, $courseIds);
        $latestQuizByCourse = $quizStats->latestQuizzesByCourseForStudent((int) $tenant->id, (int) $student->id, $courseIds);

        return view('livewire.student.my-courses', [
            'tenant' => $tenant,
            'courses' => $courses,
            'progressByCourse' => $progressByCourse,
            'averageProgress' => $averageProgress,
            'latestQuiz' => $latestQuiz,
            'latestQuizByCourse' => $latestQuizByCourse,
        ]);
    }
}
