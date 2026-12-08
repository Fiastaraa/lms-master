<?php

use App\Auth\PermissionTeam;
use App\Authorization\AccessMatrix;
use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('gives every role exactly the permissions in the access matrix', function () {
    setPermissionsTeamId(null);

    foreach (RoleName::cases() as $roleName) {
        $role = Role::findByName($roleName->value, 'web');
        $actual = $role->permissions->pluck('name')->sort()->values()->all();
        $expected = collect(AccessMatrix::for($roleName))->sort()->values()->all();

        expect($role->tenant_id)->toBeNull()
            ->and($actual)->toBe($expected);
    }
});

it('keeps super admin global without tenant course access', function () {
    $admin = User::factory()->superAdmin()->create();

    setPermissionsTeamId(PermissionTeam::PLATFORM);
    $admin = $admin->fresh();

    expect($admin->tenant_id)->toBeNull()
        ->and($admin->hasRole(RoleName::SuperAdmin->value))->toBeTrue()
        ->and($admin->can('plan.create'))->toBeTrue()
        ->and($admin->can('tenant.delete'))->toBeTrue()
        ->and($admin->can('course.view'))->toBeFalse()
        ->and($admin->can('user.student.view'))->toBeFalse()
        ->and($admin->can('progress.view_all'))->toBeFalse()
        ->and($admin->can('progress.view_aggregate'))->toBeTrue();

    $pivot = DB::table('model_has_roles')
        ->where('model_type', $admin->getMorphClass())
        ->where('model_id', $admin->id)
        ->first();

    expect((int) $pivot->tenant_id)->toBe(PermissionTeam::PLATFORM);
});

it('scopes a role assignment to the tenant team', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $guru = User::factory()->create([
        'tenant_id' => $tenantA->id,
        'email' => 'guru@ktn.test',
    ]);
    $guru->assignTenantRole(RoleName::Guru);

    setPermissionsTeamId($tenantA->id);

    expect($guru->fresh()->can('course.view_assigned'))->toBeTrue()
        ->and($guru->fresh()->can('material.create_assigned'))->toBeTrue()
        ->and($guru->fresh()->can('course.view'))->toBeFalse()
        ->and($guru->fresh()->can('course.create'))->toBeFalse()
        ->and($guru->fresh()->hasRole(RoleName::Guru->value))->toBeTrue();

    setPermissionsTeamId($tenantB->id);

    expect($guru->fresh()->can('course.view_assigned'))->toBeFalse()
        ->and($guru->fresh()->hasRole(RoleName::Guru->value))->toBeFalse();

    $pivot = DB::table('model_has_roles')
        ->where('model_id', $guru->id)
        ->first();

    expect((int) $pivot->tenant_id)->toBe($tenantA->id);
});

it('keeps siswa and mentor on their own scopes', function () {
    $tenant = Tenant::factory()->create();
    $siswa = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
    ]);
    $mentor = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'mentor@ktn.test',
        'username' => null,
    ]);
    $siswa->assignTenantRole(RoleName::Siswa);
    $mentor->assignTenantRole(RoleName::Mentor);

    setPermissionsTeamId($tenant->id);

    expect($siswa->fresh()->can('course.view_enrolled'))->toBeTrue()
        ->and($siswa->fresh()->can('quiz.attempt_own'))->toBeTrue()
        ->and($siswa->fresh()->can('course.view'))->toBeFalse()
        ->and($siswa->fresh()->can('material.create'))->toBeFalse()
        ->and($mentor->fresh()->can('progress.view_mentee'))->toBeTrue()
        ->and($mentor->fresh()->can('mentor_assignment.view_own'))->toBeTrue()
        ->and($mentor->fresh()->can('material.create'))->toBeFalse()
        ->and($mentor->fresh()->can('course.create'))->toBeFalse();
});
