<?php

namespace Database\Factories;

use App\Models\MentorAssignment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MentorAssignment>
 */
class MentorAssignmentFactory extends Factory
{
    protected $model = MentorAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tenant = Tenant::factory()->create();

        return [
            'tenant_id' => $tenant->id,
            'mentor_id' => User::factory()->create(['tenant_id' => $tenant->id])->id,
            'student_id' => User::factory()->student()->create(['tenant_id' => $tenant->id])->id,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
            'mentor_id' => User::factory()->create(['tenant_id' => $tenant->id])->id,
            'student_id' => User::factory()->student()->create(['tenant_id' => $tenant->id])->id,
        ]);
    }
}
