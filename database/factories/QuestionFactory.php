<?php

namespace Database\Factories;

use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    protected $model = Question::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'quiz_id' => fn (array $attributes) => Quiz::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'body' => fake()->sentence(6).'?',
            'position' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Question $question): void {
            if ($question->options()->exists()) {
                return;
            }

            for ($index = 0; $index < 4; $index++) {
                Option::query()->create([
                    'tenant_id' => $question->tenant_id,
                    'question_id' => $question->id,
                    'body' => 'Pilihan '.chr(65 + $index),
                    'is_correct' => $index === 0,
                ]);
            }
        });
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
