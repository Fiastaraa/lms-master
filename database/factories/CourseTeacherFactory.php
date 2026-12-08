<?php

namespace Database\Factories;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseTeacher>
 */
class CourseTeacherFactory extends Factory
{
    protected $model = CourseTeacher::class;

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
            'user_id' => function (array $attributes): int {
                $previous = getPermissionsTeamId();

                try {
                    (new PermissionSeeder)->run();
                    (new RoleSeeder)->run();

                    $teacher = User::factory()->create([
                        'tenant_id' => $attributes['tenant_id'],
                    ]);
                    $teacher->assignTenantRole(RoleName::Guru);

                    return $teacher->id;
                } finally {
                    setPermissionsTeamId($previous);
                }
            },
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }
}
