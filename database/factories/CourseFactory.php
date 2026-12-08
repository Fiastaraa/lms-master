<?php

namespace Database\Factories;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'cover_path' => null,
            'status' => CourseStatus::Draft,
            'created_by' => fn (array $attributes) => User::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }

    public function published(): static
    {
        return $this->state([
            'status' => CourseStatus::Published,
        ]);
    }
}
