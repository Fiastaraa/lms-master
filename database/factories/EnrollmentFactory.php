<?php

namespace Database\Factories;

use App\Authorization\RoleName;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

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
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Active,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
