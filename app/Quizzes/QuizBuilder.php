<?php

namespace App\Quizzes;

use App\Models\Module;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan kuis beserta seluruh soal dan opsi PG dalam satu transaksi atomik.
 */
final class QuizBuilder
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(Module $module, array $data): Quiz
    {
        $questions = self::validateQuestions($data['questions'] ?? []);

        return DB::transaction(function () use ($module, $data, $questions): Quiz {
            $quiz = Quiz::query()->create([
                'tenant_id' => $module->tenant_id,
                'module_id' => $module->id,
                'title' => trim((string) ($data['title'] ?? '')),
                'pass_score' => (int) ($data['pass_score'] ?? 75),
                'max_attempts' => self::nullableInt($data['max_attempts'] ?? null),
                'duration_minutes' => self::nullableInt($data['duration_minutes'] ?? null),
            ]);

            self::syncQuestions($quiz, $questions);

            return $quiz->load('questions.options');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(Quiz $quiz, array $data): Quiz
    {
        $questions = self::validateQuestions($data['questions'] ?? []);

        return DB::transaction(function () use ($quiz, $data, $questions): Quiz {
            $quiz->update([
                'title' => trim((string) ($data['title'] ?? '')),
                'pass_score' => (int) ($data['pass_score'] ?? 75),
                'max_attempts' => self::nullableInt($data['max_attempts'] ?? null),
                'duration_minutes' => self::nullableInt($data['duration_minutes'] ?? null),
            ]);

            self::syncQuestions($quiz, $questions);

            return $quiz->fresh(['questions.options']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public static function toFormData(Quiz $quiz): array
    {
        $quiz->loadMissing('questions.options');

        return [
            'title' => $quiz->title,
            'pass_score' => $quiz->pass_score,
            'max_attempts' => $quiz->max_attempts,
            'duration_minutes' => $quiz->duration_minutes,
            'questions' => $quiz->questions->map(fn (Question $question): array => [
                'id' => $question->id,
                'body' => $question->body,
                'options' => $question->options->map(fn (Option $option): array => [
                    'body' => $option->body,
                    'is_correct' => (bool) $option->is_correct,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{id: ?int, body: string, options: list<array{body: string, is_correct: bool}>}>
     */
    private static function validateQuestions(mixed $rawQuestions): array
    {
        if (! is_array($rawQuestions) || count($rawQuestions) < 1) {
            throw ValidationException::withMessages([
                'questions' => 'Kuis harus memiliki minimal 1 soal.',
            ]);
        }

        $normalized = [];

        foreach ($rawQuestions as $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'questions' => 'Format soal tidak valid.',
                ]);
            }

            $body = trim((string) ($item['body'] ?? ''));

            if ($body === '') {
                throw ValidationException::withMessages([
                    'questions' => 'Pertanyaan soal tidak boleh kosong.',
                ]);
            }

            $rawOptions = $item['options'] ?? [];
            $options = QuestionOptionWriter::validate(is_array($rawOptions) ? $rawOptions : []);

            $normalized[] = [
                'id' => self::nullableInt($item['id'] ?? null),
                'body' => $body,
                'options' => $options,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{id: ?int, body: string, options: list<array{body: string, is_correct: bool}>}>  $questions
     */
    private static function syncQuestions(Quiz $quiz, array $questions): void
    {
        $existing = $quiz->questions()->get()->keyBy('id');
        $keptIds = [];
        $position = 1;

        foreach ($questions as $item) {
            $id = $item['id'];

            if ($id !== null && $existing->has($id)) {
                /** @var Question $question */
                $question = $existing->get($id);
                $question->update([
                    'body' => $item['body'],
                    'position' => $position,
                ]);
                $question->syncOptions($item['options']);
            } else {
                $question = QuestionOptionWriter::create($quiz, $item['body'], $item['options'], $position);
            }

            $keptIds[] = $question->id;
            $position++;
        }

        $quiz->questions()
            ->whereNotIn('id', $keptIds)
            ->orderBy('id')
            ->get()
            ->each
            ->delete();
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
