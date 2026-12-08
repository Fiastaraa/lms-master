<?php

namespace Database\Factories;

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'slug' => fake()->unique()->slug(2),
            'logo_path' => null,
            'primary_color' => '#1D4ED8',
            'secondary_color' => '#0EA5E9',
            'status' => TenantStatus::Active,
            'plan_id' => Plan::factory(),
            'is_freepass' => false,
            'subscription_ends_at' => null,
            'grace_ends_at' => null,
            'online_class_addon' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'status' => TenantStatus::Inactive,
        ]);
    }

    public function freepass(): static
    {
        return $this->state(fn (): array => [
            'is_freepass' => true,
            'plan_id' => Plan::factory()->freepass(),
            'subscription_ends_at' => null,
            'grace_ends_at' => null,
        ]);
    }
}
