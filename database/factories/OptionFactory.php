<?php

namespace Database\Factories;

use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Option>
 */
class OptionFactory extends Factory
{
    protected $model = Option::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'question_id' => function (array $attributes): int {
                $quiz = Quiz::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ]);

                return Question::query()->create([
                    'tenant_id' => $attributes['tenant_id'],
                    'quiz_id' => $quiz->id,
                    'body' => fake()->sentence(6).'?',
                ])->id;
            },
            'body' => fake()->sentence(2),
            'is_correct' => false,
        ];
    }

    public function correct(): static
    {
        return $this->state([
            'is_correct' => true,
        ]);
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
