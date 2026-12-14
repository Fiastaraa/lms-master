<?php

namespace Database\Factories;

use App\Models\Module;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    protected $model = Quiz::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'module_id' => fn (array $attributes) => Module::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'title' => fake()->sentence(3),
            'pass_score' => 75,
            'max_attempts' => null,
            'duration_minutes' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
