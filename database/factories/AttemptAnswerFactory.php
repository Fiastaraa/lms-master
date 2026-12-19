<?php

namespace Database\Factories;

use App\Models\AttemptAnswer;
use App\Models\Option;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Tenancy\TenantQuery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttemptAnswer>
 */
class AttemptAnswerFactory extends Factory
{
    protected $model = AttemptAnswer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'attempt_id' => fn (array $attributes) => QuizAttempt::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'question_id' => function (array $attributes): int {
                $attempt = TenantQuery::findAny(QuizAttempt::class, $attributes['attempt_id']);

                if (! $attempt instanceof QuizAttempt) {
                    throw new \RuntimeException('Factory jawaban membutuhkan percobaan kuis.');
                }

                return Question::factory()->create([
                    'tenant_id' => $attempt->tenant_id,
                    'quiz_id' => $attempt->quiz_id,
                ])->id;
            },
            'option_id' => function (array $attributes): int {
                $question = TenantQuery::findAny(Question::class, $attributes['question_id']);

                if (! $question instanceof Question) {
                    throw new \RuntimeException('Factory jawaban membutuhkan soal.');
                }

                $option = TenantQuery::forTenant(Option::class, (int) $question->tenant_id)
                    ->where('question_id', $question->id)
                    ->where('is_correct', true)
                    ->first();

                if (! $option instanceof Option) {
                    throw new \RuntimeException('Factory jawaban membutuhkan pilihan benar.');
                }

                return $option->id;
            },
            'is_correct' => false,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
