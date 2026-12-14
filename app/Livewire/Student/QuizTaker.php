<?php

namespace App\Livewire\Student;

use App\Livewire\Student\Concerns\AuthorizesStudent;
use App\Models\Course;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\GradeQuiz;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Halaman pengerjaan kuis siswa: menyembunyikan kunci jawaban selama percobaan aktif,
 * menyimpan jawaban sementara, menegakkan durasi & batas coba, serta menampilkan hasil.
 */
class QuizTaker extends Component
{
    use AuthorizesStudent;

    public int $tenantId;

    public int $courseId;

    public int $quizId;

    public ?int $activeAttemptId = null;

    public ?int $viewingAttemptId = null;

    public int $currentQuestionIndex = 0;

    /**
     * @var array<int, int>
     */
    public array $selectedOptions = [];

    public ?string $errorMessage = null;

    public function mount(int $tenantId, int $courseId, int $quizId): void
    {
        $this->tenantId = $tenantId;
        $this->courseId = $courseId;
        $this->quizId = $quizId;

        [$student, , $quiz] = $this->authorizeQuiz();
        $gradeQuiz = app(GradeQuiz::class);

        $inProgress = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->whereNull('submitted_at')
            ->latest('id')
            ->first();

        if ($inProgress instanceof QuizAttempt) {
            if ($gradeQuiz->isExpired($quiz, $inProgress)) {
                $submitted = $gradeQuiz->submit($inProgress);
                $this->viewingAttemptId = $submitted->id;
            } else {
                $this->activateAttempt($inProgress);
            }

            return;
        }

        $latestSubmitted = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->whereNotNull('submitted_at')
            ->latest('id')
            ->first();

        if ($latestSubmitted instanceof QuizAttempt) {
            $this->viewingAttemptId = $latestSubmitted->id;
        }
    }

    public function startAttempt(): void
    {
        $this->errorMessage = null;
        [$student, , $quiz] = $this->authorizeQuiz();

        try {
            $attempt = app(GradeQuiz::class)->startOrResume($student, $quiz);
            $this->activateAttempt($attempt);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->errorMessage = is_string($message) && $message !== '' ? $message : 'Kuis tidak dapat dimulai.';
        }
    }

    public function selectOption(int $questionId, int $optionId): void
    {
        $this->errorMessage = null;
        [$student] = $this->authorizeQuiz();

        if ($this->activeAttemptId === null) {
            return;
        }

        $attempt = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $this->quizId)
            ->where('student_id', $student->id)
            ->find($this->activeAttemptId);

        if (! $attempt instanceof QuizAttempt) {
            return;
        }

        try {
            app(GradeQuiz::class)->saveAnswer($student, $attempt, $questionId, $optionId);
            $this->selectedOptions[$questionId] = $optionId;
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->errorMessage = is_string($message) && $message !== '' ? $message : 'Jawaban tidak dapat disimpan.';

            $refreshed = $attempt->fresh();
            if ($refreshed instanceof QuizAttempt && $refreshed->submitted_at !== null) {
                $this->activeAttemptId = null;
                $this->viewingAttemptId = $refreshed->id;
                $this->selectedOptions = [];
            }
        }
    }

    public function goToQuestion(int $index): void
    {
        if ($index >= 0) {
            $this->currentQuestionIndex = $index;
        }
    }

    public function previousQuestion(): void
    {
        if ($this->currentQuestionIndex > 0) {
            $this->currentQuestionIndex--;
        }
    }

    public function nextQuestion(): void
    {
        $this->currentQuestionIndex++;
    }

    public function submitQuiz(): void
    {
        $this->errorMessage = null;
        [$student] = $this->authorizeQuiz();

        if ($this->activeAttemptId === null) {
            return;
        }

        $attempt = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $this->quizId)
            ->where('student_id', $student->id)
            ->find($this->activeAttemptId);

        if (! $attempt instanceof QuizAttempt) {
            return;
        }

        $submitted = app(GradeQuiz::class)->submit($attempt, $this->selectedOptions);

        $this->activeAttemptId = null;
        $this->viewingAttemptId = $submitted->id;
        $this->selectedOptions = [];
        $this->currentQuestionIndex = 0;
    }

    public function viewAttempt(int $attemptId): void
    {
        [$student] = $this->authorizeQuiz();

        $attempt = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $this->quizId)
            ->where('student_id', $student->id)
            ->whereNotNull('submitted_at')
            ->find($attemptId);

        if ($attempt instanceof QuizAttempt) {
            $this->activeAttemptId = null;
            $this->viewingAttemptId = $attempt->id;
        }
    }

    public function render(): View
    {
        [$student, $course, $quiz] = $this->authorizeQuiz();
        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $gradeQuiz = app(GradeQuiz::class);

        $activeAttempt = null;
        if ($this->activeAttemptId !== null) {
            $candidate = QuizAttempt::query()
                ->where('tenant_id', $this->tenantId)
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->find($this->activeAttemptId);

            if ($candidate instanceof QuizAttempt && $candidate->submitted_at === null) {
                if ($gradeQuiz->isExpired($quiz, $candidate)) {
                    $submitted = $gradeQuiz->submit($candidate);
                    $this->activeAttemptId = null;
                    $this->viewingAttemptId = $submitted->id;
                    $this->selectedOptions = [];
                } else {
                    $activeAttempt = $candidate;
                }
            } elseif ($candidate instanceof QuizAttempt) {
                $this->activeAttemptId = null;
                $this->viewingAttemptId = $candidate->id;
            }
        }

        // Penting: saat percobaan sedang berlangsung, jangan pernah ambil atau kirim kolom is_correct ke klien.
        $activeQuestions = [];
        $deadlineIso = null;

        if ($activeAttempt instanceof QuizAttempt) {
            $questions = Question::query()
                ->where('tenant_id', $this->tenantId)
                ->where('quiz_id', $quiz->id)
                ->select(['id', 'quiz_id', 'body', 'position'])
                ->with(['options' => fn ($query) => $query->select(['id', 'question_id', 'body'])->orderBy('id')])
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $activeQuestions = $questions->map(fn (Question $question): array => [
                'id' => $question->id,
                'body' => $question->body,
                'options' => $question->options->map(fn (Option $option): array => [
                    'id' => $option->id,
                    'body' => $option->body,
                ])->values()->all(),
            ])->values()->all();

            if ($activeQuestions !== []) {
                $this->currentQuestionIndex = max(0, min($this->currentQuestionIndex, count($activeQuestions) - 1));
            } else {
                $this->currentQuestionIndex = 0;
            }

            $deadlineIso = $gradeQuiz->deadlineFor($quiz, $activeAttempt)?->toIso8601String();
        }

        $completedAttempts = QuizAttempt::query()
            ->where('tenant_id', $this->tenantId)
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->whereNotNull('submitted_at')
            ->latest('id')
            ->get();

        $reviewData = null;
        $viewingAttempt = null;

        if (! $activeAttempt instanceof QuizAttempt && $this->viewingAttemptId !== null) {
            $viewingAttempt = $completedAttempts->firstWhere('id', $this->viewingAttemptId)
                ?? $completedAttempts->first();

            if ($viewingAttempt instanceof QuizAttempt) {
                $this->viewingAttemptId = $viewingAttempt->id;
                $reviewData = $gradeQuiz->review($viewingAttempt);
            }
        }

        $questionsCount = $quiz->questions()->count();
        $remainingAttempts = $gradeQuiz->remainingAttempts($student, $quiz);
        $canRetry = ! $activeAttempt instanceof QuizAttempt
            && ($remainingAttempts === null || $remainingAttempts > 0);

        return view('livewire.student.quiz-taker', [
            'tenant' => $tenant,
            'course' => $course,
            'quiz' => $quiz,
            'questionsCount' => $questionsCount,
            'activeAttempt' => $activeAttempt,
            'activeQuestions' => $activeQuestions,
            'deadlineIso' => $deadlineIso,
            'completedAttempts' => $completedAttempts,
            'viewingAttempt' => $viewingAttempt,
            'reviewData' => $reviewData,
            'remainingAttempts' => $remainingAttempts,
            'canRetry' => $canRetry,
        ]);
    }

    private function activateAttempt(QuizAttempt $attempt): void
    {
        $this->activeAttemptId = $attempt->id;
        $this->viewingAttemptId = null;
        $this->currentQuestionIndex = 0;

        $this->selectedOptions = $attempt->answers()
            ->pluck('option_id', 'question_id')
            ->map(fn (mixed $optionId): int => (int) $optionId)
            ->all();
    }

    /**
     * @return array{0: User, 1: Course, 2: Quiz}
     */
    private function authorizeQuiz(): array
    {
        $student = $this->authorizeStudent($this->tenantId);

        $course = Course::query()
            ->where('tenant_id', $this->tenantId)
            ->findOrFail($this->courseId);

        $quiz = Quiz::query()
            ->where('tenant_id', $this->tenantId)
            ->findOrFail($this->quizId);

        $belongsToCourse = $quiz->module()
            ->where('tenant_id', $this->tenantId)
            ->where('course_id', $course->id)
            ->exists();

        abort_unless($belongsToCourse, 404);

        abort_unless(
            Gate::forUser($student)->allows('view', $course)
            && Gate::forUser($student)->allows('view', $quiz),
            403,
            'Kamu tidak memiliki akses ke kuis ini.'
        );

        return [$student, $course, $quiz];
    }
}
