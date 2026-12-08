<?php

namespace Database\Factories;

use App\Enums\PlanInterval;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Plan '.fake()->unique()->words(2, true),
            'interval' => PlanInterval::Monthly,
            'price_idr' => 150_000,
            'yearly_discount_percent' => 0,
            'student_limit' => 500,
            'storage_quota_mb' => 5120,
            'max_upload_mb' => 20,
            'has_online_class_addon' => false,
            'addon_price_idr' => 0,
            'is_freepass' => false,
            'is_active' => true,
        ];
    }

    public function yearly(): static
    {
        return $this->state(fn (): array => [
            'interval' => PlanInterval::Yearly,
            'price_idr' => 1_440_000,
            'yearly_discount_percent' => 20,
        ]);
    }

    public function freepass(): static
    {
        return $this->state(fn (): array => [
            'name' => 'FreePass '.fake()->unique()->numerify('###'),
            'interval' => PlanInterval::Monthly,
            'price_idr' => 0,
            'yearly_discount_percent' => 0,
            'is_freepass' => true,
        ]);
    }
}
