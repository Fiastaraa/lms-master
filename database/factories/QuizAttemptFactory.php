<?php

namespace Database\Factories;

use App\Authorization\RoleName;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAttempt>
 */
class QuizAttemptFactory extends Factory
{
    protected $model = QuizAttempt::class;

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
            'student_id' => function (array $attributes): int {
                $previous = getPermissionsTeamId();

                try {
                    (new PermissionSeeder)->run();
                    (new RoleSeeder)->run();

                    $student = User::factory()->student()->create([
                        'tenant_id' => $attributes['tenant_id'],
                    ]);
                    $student->assignTenantRole(RoleName::Siswa);

                    return $student->id;
                } finally {
                    setPermissionsTeamId($previous);
                }
            },
            'score' => null,
            'passed' => false,
            'started_at' => now(),
            'submitted_at' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
