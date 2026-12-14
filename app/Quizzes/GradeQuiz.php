<?php

namespace App\Quizzes;

use App\Authorization\RoleName;
use App\Models\AttemptAnswer;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Mengelola siklus pengerjaan kuis siswa: mulai/lanjut percobaan, simpan jawaban sementara,
 * validasi durasi & batas coba, serta penilaian otomatis di server.
 */
final class GradeQuiz
{
    public function startOrResume(User $student, Quiz $quiz): QuizAttempt
    {
        if ($student->roleName() !== RoleName::Siswa || ! Gate::forUser($student)->allows('view', $quiz)) {
            throw new AuthorizationException('Siswa tidak berhak mengakses kuis ini.');
        }

        return DB::transaction(function () use ($student, $quiz): QuizAttempt {
            $activeAttempt = QuizAttempt::query()
                ->where('tenant_id', $quiz->tenant_id)
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->whereNull('submitted_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($activeAttempt instanceof QuizAttempt) {
                if (! $this->isExpired($quiz, $activeAttempt)) {
                    return $activeAttempt;
                }

                $this->finalizeAttempt($activeAttempt, []);
            }

            $usedAttempts = QuizAttempt::query()
                ->where('tenant_id', $quiz->tenant_id)
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->whereNotNull('submitted_at')
                ->count();

            if ($quiz->max_attempts !== null && $usedAttempts >= $quiz->max_attempts) {
                throw ValidationException::withMessages([
                    'quiz' => 'Batas percobaan kuis sudah habis.',
                ]);
            }

            return QuizAttempt::query()->create([
                'tenant_id' => $quiz->tenant_id,
                'quiz_id' => $quiz->id,
                'student_id' => $student->id,
                'score' => null,
                'passed' => false,
                'started_at' => now(),
                'submitted_at' => null,
            ]);
        });
    }

    public function saveAnswer(User $student, QuizAttempt $attempt, int $questionId, int $optionId): AttemptAnswer
    {
        $quiz = $attempt->quiz()->firstOrFail();

        if ($attempt->student_id !== $student->id || $student->roleName() !== RoleName::Siswa || ! Gate::forUser($student)->allows('view', $quiz)) {
            throw new AuthorizationException('Siswa tidak berhak menyimpan jawaban pada percobaan ini.');
        }

        if ($attempt->submitted_at !== null) {
            throw ValidationException::withMessages([
                'attempt' => 'Percobaan kuis ini sudah dikumpulkan.',
            ]);
        }

        if ($this->isExpired($quiz, $attempt)) {
            $this->submit($attempt);

            throw ValidationException::withMessages([
                'attempt' => 'Waktu pengerjaan kuis telah berakhir.',
            ]);
        }

        $question = Question::query()
            ->where('tenant_id', $attempt->tenant_id)
            ->where('quiz_id', $quiz->id)
            ->find($questionId);

        if (! $question instanceof Question) {
            throw ValidationException::withMessages([
                'question_id' => 'Soal tidak ditemukan dalam kuis ini.',
            ]);
        }

        $option = Option::query()
            ->where('tenant_id', $attempt->tenant_id)
            ->where('question_id', $question->id)
            ->find($optionId);

        if (! $option instanceof Option) {
            throw ValidationException::withMessages([
                'option_id' => 'Pilihan jawaban tidak valid untuk soal ini.',
            ]);
        }

        return AttemptAnswer::query()->updateOrCreate(
            [
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
            ],
            [
                'tenant_id' => $attempt->tenant_id,
                'option_id' => $option->id,
            ],
        );
    }

    /**
     * @param  array<int|string, int|string|null>  $selectedOptions
     */
    public function submit(QuizAttempt $attempt, array $selectedOptions = []): QuizAttempt
    {
        return DB::transaction(fn (): QuizAttempt => $this->finalizeAttempt($attempt, $selectedOptions));
    }

    public function isExpired(Quiz $quiz, QuizAttempt $attempt): bool
    {
        if ($quiz->duration_minutes === null || $attempt->started_at === null) {
            return false;
        }

        return now()->greaterThanOrEqualTo($this->deadlineFor($quiz, $attempt));
    }

    public function deadlineFor(Quiz $quiz, QuizAttempt $attempt): ?CarbonImmutable
    {
        if ($quiz->duration_minutes === null || $attempt->started_at === null) {
            return null;
        }

        return CarbonImmutable::instance($attempt->started_at)->addMinutes($quiz->duration_minutes);
    }

    public function remainingAttempts(User $student, Quiz $quiz): ?int
    {
        if ($quiz->max_attempts === null) {
            return null;
        }

        $used = QuizAttempt::query()
            ->where('tenant_id', $quiz->tenant_id)
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->whereNotNull('submitted_at')
            ->count();

        return max(0, $quiz->max_attempts - $used);
    }

    /**
     * Menyusun rincian koreksi jawaban hanya untuk percobaan yang sudah dikumpulkan.
     *
     * @return array{
     *     score: int,
     *     pass_score: int,
     *     passed: bool,
     *     correct_count: int,
     *     total_count: int,
     *     questions: list<array{
     *         id: int,
     *         body: string,
     *         is_correct: bool,
     *         selected_option_id: ?int,
     *         correct_option_id: ?int,
     *         options: list<array{id: int, body: string, is_correct: bool, is_selected: bool}>
     *     }>
     * }
     */
    public function review(QuizAttempt $attempt): array
    {
        if ($attempt->submitted_at === null) {
            throw ValidationException::withMessages([
                'attempt' => 'Kunci jawaban tidak tersedia sebelum kuis dikumpulkan.',
            ]);
        }

        $quiz = $attempt->quiz()->with('questions.options')->firstOrFail();
        $answersByQuestion = $attempt->answers()->get()->keyBy('question_id');

        $correctCount = 0;
        $questionRows = [];

        foreach ($quiz->questions as $question) {
            $selectedId = $answersByQuestion->get($question->id)?->option_id;
            $selectedId = $selectedId !== null ? (int) $selectedId : null;
            $correctOption = $question->options->firstWhere('is_correct', true);
            $correctId = $correctOption instanceof Option ? $correctOption->id : null;
            $isCorrect = $selectedId !== null && $correctId !== null && $selectedId === $correctId;

            if ($isCorrect) {
                $correctCount++;
            }

            $questionRows[] = [
                'id' => $question->id,
                'body' => $question->body,
                'is_correct' => $isCorrect,
                'selected_option_id' => $selectedId,
                'correct_option_id' => $correctId,
                'options' => $question->options->map(fn (Option $option): array => [
                    'id' => $option->id,
                    'body' => $option->body,
                    'is_correct' => (bool) $option->is_correct,
                    'is_selected' => $selectedId !== null && $option->id === $selectedId,
                ])->values()->all(),
            ];
        }

        return [
            'score' => (int) ($attempt->score ?? 0),
            'pass_score' => (int) $quiz->pass_score,
            'passed' => (bool) $attempt->passed,
            'correct_count' => $correctCount,
            'total_count' => $quiz->questions->count(),
            'questions' => $questionRows,
        ];
    }

    /**
     * @param  array<int|string, int|string|null>  $selectedOptions
     */
    private function finalizeAttempt(QuizAttempt $attempt, array $selectedOptions): QuizAttempt
    {
        /** @var QuizAttempt $locked */
        $locked = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

        if ($locked->submitted_at !== null) {
            return $locked;
        }

        /** @var Quiz $quiz */
        $quiz = Quiz::query()
            ->with('questions.options')
            ->findOrFail($locked->quiz_id);

        if (! $this->isExpired($quiz, $locked) && $selectedOptions !== []) {
            $this->persistDraftSelections($locked, $quiz, $selectedOptions);
        }

        $questions = $quiz->questions;
        $answersByQuestion = $locked->answers()->get()->keyBy('question_id');

        $total = $questions->count();
        $correct = 0;

        foreach ($questions as $question) {
            $chosenOptionId = $answersByQuestion->get($question->id)?->option_id;

            if ($chosenOptionId === null) {
                continue;
            }

            $matched = $question->options->first(
                fn (Option $option): bool => $option->id === (int) $chosenOptionId && (bool) $option->is_correct
            );

            if ($matched instanceof Option) {
                $correct++;
            }
        }

        $score = $total > 0 ? (int) round(($correct / $total) * 100) : 0;

        $locked->update([
            'score' => $score,
            'passed' => $score >= (int) $quiz->pass_score,
            'submitted_at' => now(),
        ]);

        return $locked->fresh() ?? $locked;
    }

    /**
     * @param  array<int|string, int|string|null>  $selectedOptions
     */
    private function persistDraftSelections(QuizAttempt $attempt, Quiz $quiz, array $selectedOptions): void
    {
        $questionsById = $quiz->questions->keyBy('id');

        foreach ($selectedOptions as $rawQuestionId => $rawOptionId) {
            if ($rawOptionId === null || $rawOptionId === '') {
                continue;
            }

            $question = $questionsById->get((int) $rawQuestionId);

            if (! $question instanceof Question) {
                continue;
            }

            $option = $question->options->firstWhere('id', (int) $rawOptionId);

            if (! $option instanceof Option) {
                continue;
            }

            AttemptAnswer::query()->updateOrCreate(
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'tenant_id' => $attempt->tenant_id,
                    'option_id' => $option->id,
                ],
            );
        }
    }
}
