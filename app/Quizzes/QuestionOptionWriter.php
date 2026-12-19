<?php

namespace App\Quizzes;

use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan soal dan opsinya secara atomik agar aturan 2–5 opsi dengan
 * tepat satu jawaban benar selalu terpenuhi.
 */
final class QuestionOptionWriter
{
    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 5;

    /**
     * Kedalaman penulisan atomik. Model menolak soal yang disimpan di luar blok ini
     * supaya baris questions tidak pernah commit tanpa opsi yang sudah divalidasi.
     */
    private static int $atomicDepth = 0;

    public static function isAtomic(): bool
    {
        return self::$atomicDepth > 0;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private static function atomic(callable $callback): mixed
    {
        self::$atomicDepth++;

        try {
            return DB::transaction($callback);
        } finally {
            self::$atomicDepth--;
        }
    }

    /**
     * @param  array<int, array{body?: mixed, is_correct?: mixed}>  $options
     * @return list<array{body: string, is_correct: bool}>
     */
    public static function validate(array $options): array
    {
        if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            throw ValidationException::withMessages([
                'options' => 'Setiap soal harus memiliki 2 sampai 5 pilihan jawaban.',
            ]);
        }

        $normalized = [];
        $correctCount = 0;

        foreach ($options as $option) {
            $body = trim((string) ($option['body'] ?? ''));

            if ($body === '') {
                throw ValidationException::withMessages([
                    'options' => 'Teks pilihan jawaban tidak boleh kosong.',
                ]);
            }

            $isCorrect = (bool) ($option['is_correct'] ?? false);

            if ($isCorrect) {
                $correctCount++;
            }

            $normalized[] = [
                'body' => $body,
                'is_correct' => $isCorrect,
            ];
        }

        if ($correctCount !== 1) {
            throw ValidationException::withMessages([
                'options' => 'Setiap soal harus memiliki tepat satu jawaban benar.',
            ]);
        }

        return $normalized;
    }

    /**
     * @param  array<int, array{body?: mixed, is_correct?: mixed}>  $options
     */
    public static function create(Quiz $quiz, string $body, array $options, ?int $position = null): Question
    {
        $normalized = self::validate($options);

        return self::atomic(function () use ($quiz, $body, $normalized, $position): Question {
            $question = Question::query()->create([
                'tenant_id' => $quiz->tenant_id,
                'quiz_id' => $quiz->id,
                'body' => trim($body),
                'position' => $position,
            ]);

            self::replaceOptions($question, $normalized);

            return $question->load('options');
        });
    }

    /**
     * @param  array<int, array{body?: mixed, is_correct?: mixed}>  $options
     * @return Collection<int, Option>
     */
    public static function sync(Question $question, array $options): Collection
    {
        $normalized = self::validate($options);

        return self::atomic(function () use ($question, $normalized): Collection {
            self::replaceOptions($question, $normalized);

            return $question->options()->get();
        });
    }

    /**
     * @param  list<array{body: string, is_correct: bool}>  $normalized
     */
    private static function replaceOptions(Question $question, array $normalized): void
    {
        Option::withoutSingleCorrectGuard((int) $question->id, function () use ($question, $normalized): void {
            $question->options()->orderBy('id')->get()->each->delete();

            foreach ($normalized as $option) {
                Option::query()->create([
                    'tenant_id' => $question->tenant_id,
                    'question_id' => $question->id,
                    'body' => $option['body'],
                    'is_correct' => $option['is_correct'],
                ]);
            }
        });
    }
}
