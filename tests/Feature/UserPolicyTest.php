<?php

use App\Authorization\RoleGrant;
use App\Authorization\RoleName;
use App\Models\MentorAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Users\TenantUserManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function policyUser(Tenant $tenant, RoleName $role, array $overrides = []): User
{
    $factory = $role === RoleName::Siswa
        ? User::factory()->student()
        : User::factory();

    $user = $factory->create(array_merge([
        'tenant_id' => $tenant->id,
        'email' => $role === RoleName::Siswa ? null : $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('###').'@ktn.test',
        'username' => $role === RoleName::Siswa ? 'siswa_'.$tenant->id.'_'.fake()->unique()->numerify('###') : null,
    ], $overrides));
    $user->assignTenantRole($role);

    return $user->fresh();
}

it('follows the access matrix for every role', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $admin = policyUser($tenant, RoleName::AdminTenant);
    $kurikulum = policyUser($tenant, RoleName::Kurikulum);
    $guru = policyUser($tenant, RoleName::Guru);
    $mentor = policyUser($tenant, RoleName::Mentor);
    $siswa = policyUser($tenant, RoleName::Siswa, ['username' => 'budi.s']);
    $lain = policyUser($tenant, RoleName::Siswa, ['username' => 'siti.a', 'name' => 'Siti']);
    $asing = policyUser($other, RoleName::Siswa, ['username' => 'asing.s']);
    $super = User::factory()->superAdmin()->create();

    MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $mentor->id,
        'student_id' => $siswa->id,
    ]);

    $allows = fn (User $actor, string $ability, mixed $subject = User::class): bool => Gate::forUser($actor)->allows($ability, $subject);

    expect($allows($admin, 'viewAny'))->toBeTrue()
        ->and($allows($admin, 'view', $admin))->toBeTrue()
        ->and($allows($admin, 'view', $guru))->toBeTrue()
        ->and($allows($admin, 'view', $siswa))->toBeTrue()
        ->and($allows($admin, 'view', $asing))->toBeFalse()
        ->and($allows($admin, 'create'))->toBeTrue()
        ->and($allows($admin, 'update', $guru))->toBeTrue()
        ->and($allows($admin, 'update', $siswa))->toBeTrue()
        ->and($allows($admin, 'delete', $siswa))->toBeTrue()
        ->and($allows($admin, 'update', $admin))->toBeFalse()
        ->and($allows($admin, 'delete', $admin))->toBeFalse()
        ->and($allows($admin, 'resetPassword', $siswa))->toBeTrue()
        ->and($allows($admin, 'resetPassword', $admin))->toBeFalse();

    expect($allows($kurikulum, 'view', $admin))->toBeFalse()
        ->and($allows($kurikulum, 'view', $guru))->toBeTrue()
        ->and($allows($kurikulum, 'view', $siswa))->toBeTrue()
        ->and($allows($kurikulum, 'view', $asing))->toBeFalse()
        ->and($allows($kurikulum, 'create'))->toBeFalse()
        ->and($allows($kurikulum, 'update', $siswa))->toBeFalse()
        ->and($allows($kurikulum, 'delete', $guru))->toBeFalse()
        ->and($allows($kurikulum, 'resetPassword', $siswa))->toBeFalse();

    expect($allows($guru, 'view', $admin))->toBeFalse()
        ->and($allows($guru, 'view', $kurikulum))->toBeTrue()
        ->and($allows($guru, 'view', $siswa))->toBeFalse()
        ->and($allows($guru, 'view', $asing))->toBeFalse()
        ->and($allows($guru, 'create'))->toBeFalse()
        ->and($allows($guru, 'update', $siswa))->toBeFalse();

    expect($allows($mentor, 'view', $guru))->toBeFalse()
        ->and($allows($mentor, 'view', $siswa))->toBeTrue()
        ->and($allows($mentor, 'view', $lain))->toBeFalse()
        ->and($allows($mentor, 'view', $asing))->toBeFalse()
        ->and($allows($mentor, 'create'))->toBeFalse()
        ->and($allows($mentor, 'update', $siswa))->toBeFalse()
        ->and($mentor->mentees()->pluck('users.id')->all())->toBe([$siswa->id]);

    expect($allows($siswa, 'view', $siswa))->toBeTrue()
        ->and($allows($siswa, 'update', $siswa))->toBeTrue()
        ->and($allows($siswa, 'view', $lain))->toBeFalse()
        ->and($allows($siswa, 'update', $lain))->toBeFalse()
        ->and($allows($siswa, 'delete', $siswa))->toBeFalse()
        ->and($allows($siswa, 'create'))->toBeFalse();

    expect($allows($super, 'view', $admin))->toBeTrue()
        ->and($allows($super, 'update', $admin))->toBeTrue()
        ->and($allows($super, 'view', $siswa))->toBeFalse()
        ->and($allows($super, 'update', $siswa))->toBeFalse()
        ->and($allows($super, 'create'))->toBeTrue()
        ->and($allows($admin, 'deleteAny'))->toBeFalse();
});

it('stops a tenant admin from granting super admin or another tenant admin', function () {
    $tenant = Tenant::factory()->create();
    $admin = policyUser($tenant, RoleName::AdminTenant);
    $grant = app(RoleGrant::class);

    expect(fn () => $grant->assert($admin, RoleName::SuperAdmin, 'create'))
        ->toThrow(ValidationException::class);

    try {
        $grant->assert($admin, RoleName::SuperAdmin, 'create');
    } catch (ValidationException $exception) {
        expect($exception->errors()['role'][0])->toBe('Admin tenant tidak boleh membuat super admin.');
    }

    try {
        $grant->assert($admin, RoleName::AdminTenant, 'create');
    } catch (ValidationException $exception) {
        expect($exception->errors()['role'][0])->toBe('Kamu tidak boleh memberikan peran Admin Tenant.');
    }

    expect($grant->allows($admin, RoleName::Guru, 'create'))->toBeTrue()
        ->and($grant->allows($admin, RoleName::Mentor, 'create'))->toBeTrue()
        ->and($grant->allows($admin, RoleName::Kurikulum, 'create'))->toBeTrue()
        ->and($grant->allows($admin, RoleName::Siswa, 'create'))->toBeTrue()
        ->and($grant->allows(User::factory()->superAdmin()->create(), RoleName::Siswa, 'create'))->toBeFalse();

    try {
        app(TenantUserManager::class)->create($admin, $tenant, [
            'name' => 'Penyusup',
            'role' => RoleName::SuperAdmin->value,
            'email' => 'penyusup@ktn.test',
            'password' => 'password-awal',
            'password_confirmation' => 'password-awal',
            'password_mode' => 'set',
            'is_active' => true,
        ]);
        $this->fail('Super admin seharusnya ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['role'][0])->toBe('Admin tenant tidak boleh membuat super admin.');
    }

    expect(User::query()->withoutGlobalScope('tenant')->where('email', 'penyusup@ktn.test')->exists())->toBeFalse();
});

it('lets a mentor read only their own assignment', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $admin = policyUser($tenant, RoleName::AdminTenant);
    $mentor = policyUser($tenant, RoleName::Mentor);
    $siswa = policyUser($tenant, RoleName::Siswa, ['username' => 'budi.s']);
    $kurikulum = policyUser($tenant, RoleName::Kurikulum);

    $assignment = MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $mentor->id,
        'student_id' => $siswa->id,
    ]);
    $foreign = MentorAssignment::query()->create([
        'tenant_id' => $other->id,
        'mentor_id' => policyUser($other, RoleName::Mentor)->id,
        'student_id' => policyUser($other, RoleName::Siswa, ['username' => 'asing.s'])->id,
    ]);

    expect(Gate::forUser($admin)->allows('view', $assignment))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $assignment))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $assignment))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $foreign))->toBeFalse()
        ->and(Gate::forUser($mentor)->allows('view', $assignment))->toBeTrue()
        ->and(Gate::forUser($mentor)->allows('create', MentorAssignment::class))->toBeFalse()
        ->and(Gate::forUser($mentor)->allows('update', $assignment))->toBeFalse()
        ->and(Gate::forUser($kurikulum)->allows('view', $assignment))->toBeFalse();
});
