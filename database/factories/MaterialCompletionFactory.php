<?php

namespace Database\Factories;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaterialCompletion>
 */
class MaterialCompletionFactory extends Factory
{
    protected $model = MaterialCompletion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'material_id' => function (array $attributes): int {
                $tenantId = (int) $attributes['tenant_id'];
                $course = Course::factory()->create(['tenant_id' => $tenantId]);
                $module = Module::query()->create([
                    'tenant_id' => $tenantId,
                    'course_id' => $course->id,
                    'title' => 'Modul '.fake()->words(2, true),
                ]);

                return Material::factory()->create([
                    'tenant_id' => $tenantId,
                    'module_id' => $module->id,
                ])->id;
            },
            'student_id' => function (array $attributes): int {
                $tenantId = (int) $attributes['tenant_id'];
                $previous = getPermissionsTeamId();

                try {
                    (new PermissionSeeder)->run();
                    (new RoleSeeder)->run();

                    $student = User::factory()->student()->create(['tenant_id' => $tenantId]);
                    $student->assignTenantRole(RoleName::Siswa);

                    return $student->id;
                } finally {
                    setPermissionsTeamId($previous);
                }
            },
            'completed_at' => now(),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->id]);
    }
}
