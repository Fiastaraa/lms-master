<?php

namespace Database\Factories;

use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\Tenant;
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
                $attempt = QuizAttempt::query()->withoutGlobalScope('tenant')->findOrFail($attributes['attempt_id']);

                return Question::factory()->create([
                    'tenant_id' => $attempt->tenant_id,
                    'quiz_id' => $attempt->quiz_id,
                ])->id;
            },
            'option_id' => function (array $attributes): int {
                $question = Question::query()->withoutGlobalScope('tenant')->findOrFail($attributes['question_id']);

                return $question->options()->firstOrFail()->id;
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
