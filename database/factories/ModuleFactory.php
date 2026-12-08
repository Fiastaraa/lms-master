<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Module;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Module>
 */
class ModuleFactory extends Factory
{
    protected $model = Module::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'course_id' => fn (array $attributes) => Course::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'title' => fake()->sentence(3),
            'position' => 1,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
