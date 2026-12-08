<?php

use App\Authorization\RoleName;
use App\Filament\App\Resources\UserResource\Pages\CreateUser;
use App\Filament\App\Resources\UserResource\Pages\EditUser;
use App\Filament\App\Resources\UserResource\Pages\ListUsers;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use App\Quota\StudentQuota;
use App\Support\TenantContext;
use App\Users\InitialPassword;
use App\Users\TenantUserManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function makeStaff(Tenant $tenant, RoleName $role, array $overrides = []): User
{
    $user = User::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'email' => $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('###').'@ktn.test',
        'password' => 'password',
    ], $overrides));
    $user->assignTenantRole($role);

    return $user->fresh();
}

function bootTenantPanel(User $user, Tenant $tenant): void
{
    test()->flushSession();
    app()->instance('redirect', new Redirector(app('url')));
    test()->actingAs($user);
    setPermissionsTeamId($tenant->id);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);
    TenantContext::set($tenant);
}

function studentInput(array $overrides = []): array
{
    return array_merge([
        'account_kind' => 'siswa',
        'role' => RoleName::Siswa->value,
        'name' => 'Budi Santoso',
        'username' => 'budi.s',
        'email' => null,
        'is_active' => true,
        'password_mode' => 'set',
        'password' => 'password-awal',
        'password_confirmation' => 'password-awal',
        'mentor_ids' => [],
    ], $overrides);
}

it('lets a tenant admin create staff and a student who signs in with the new username', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    $mentor = makeStaff($tenant, RoleName::Mentor, ['name' => 'Mentor Satu', 'email' => 'mentor.satu@ktn.test']);
    bootTenantPanel($admin, $tenant);

    foreach ([
        RoleName::Guru->value => ['name' => 'Guru Satu', 'email' => 'guru.satu@ktn.test', 'username' => null],
        RoleName::Mentor->value => ['name' => 'Mentor Dua', 'email' => 'mentor.dua@ktn.test', 'username' => 'mentor.dua'],
        RoleName::Kurikulum->value => ['name' => 'Kurikulum Satu', 'email' => 'kurikulum.satu@ktn.test', 'username' => ''],
    ] as $role => $fields) {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'account_kind' => 'staf',
                'role' => $role,
                'name' => $fields['name'],
                'username' => $fields['username'],
                'email' => $fields['email'],
                'is_active' => true,
                'password_mode' => 'set',
                'password' => 'password-staf',
                'password_confirmation' => 'password-staf',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['mentor_ids' => [$mentor->id]]))
        ->call('create')
        ->assertHasNoFormErrors();

    $student = User::query()->withoutGlobalScope('tenant')->where('username', 'budi.s')->firstOrFail();
    setPermissionsTeamId($tenant->id);

    expect($student->email)->toBeNull()
        ->and($student->tenant_id)->toBe($tenant->id)
        ->and($student->fresh()->roleName())->toBe(RoleName::Siswa)
        ->and($student->mentors()->pluck('users.id')->all())->toBe([$mentor->id])
        ->and(User::query()->withoutGlobalScope('tenant')->where('email', 'guru.satu@ktn.test')->firstOrFail()->roleName())->toBe(RoleName::Guru)
        ->and(User::query()->withoutGlobalScope('tenant')->where('email', 'mentor.dua@ktn.test')->firstOrFail()->username)->toBe('mentor.dua')
        ->and(User::query()->withoutGlobalScope('tenant')->where('email', 'kurikulum.satu@ktn.test')->firstOrFail()->username)->toBeNull();

    auth()->logout();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'Budi.S',
        'password' => 'password-awal',
    ])->assertRedirect(route('tenant.home', $tenant));

    $this->assertAuthenticatedAs($student);
});

it('shows a generated student password once and resets it later without email', function () {
    Notification::fake();
    $this->app->instance(InitialPassword::class, new class extends InitialPassword
    {
        public function generate(): string
        {
            return 'awal-aman-12';
        }
    });

    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    bootTenantPanel($admin, $tenant);

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput([
            'password_mode' => 'generate',
            'password' => null,
            'password_confirmation' => null,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $bodies = collect(session('filament.notifications', []))->pluck('body')->implode(' ');
    expect($bodies)->toContain('awal-aman-12')
        ->and($bodies)->toContain('hanya ditampilkan sekali');

    $student = User::query()->withoutGlobalScope('tenant')->where('username', 'budi.s')->firstOrFail();
    expect(Hash::check('awal-aman-12', $student->password))->toBeTrue()
        ->and($student->password)->not->toContain('awal-aman-12')
        ->and($student->email)->toBeNull();

    session()->forget('filament.notifications');
    $this->app->instance('redirect', new Redirector($this->app->make('url')));

    $this->actingAs($admin)
        ->get('/bimbel-ktn/admin/users/'.$student->id.'/edit')
        ->assertOk()
        ->assertDontSee('awal-aman-12');

    bootTenantPanel($admin, $tenant);
    Notification::assertNothingSent();

    Livewire::test(ListUsers::class)
        ->callTableAction('resetPassword', $student, data: [
            'password_mode' => 'set',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ]);

    Notification::assertNothingSent();
    expect(Hash::check('password-baru', $student->fresh()->password))->toBeTrue()
        ->and(Hash::check('awal-aman-12', $student->fresh()->password))->toBeFalse();

    auth()->logout();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'password-baru',
    ])->assertRedirect(route('tenant.home', $tenant));
});

it('emails a set-password link when staff is invited', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    bootTenantPanel($admin, $tenant);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'account_kind' => 'staf',
            'role' => RoleName::Guru->value,
            'name' => 'Guru Undang',
            'username' => null,
            'email' => 'Guru.Undang@ktn.test',
            'is_active' => true,
            'password_mode' => 'invite',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $guru = User::query()->withoutGlobalScope('tenant')->where('email', 'guru.undang@ktn.test')->firstOrFail();

    Notification::assertSentTo($guru, SetPasswordNotification::class, function (SetPasswordNotification $notification) use ($guru): bool {
        expect($notification->toMail($guru)->subject)->toBe('Atur kata sandi akun Guru');

        return true;
    });
});

it('rejects a duplicate username in the tenant and accepts the same username elsewhere', function () {
    $plan = Plan::factory()->create(['student_limit' => 10]);
    $tenantA = Tenant::factory()->create(['plan_id' => $plan->id, 'slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['plan_id' => $plan->id, 'slug' => 'tenant-b']);
    $adminA = makeStaff($tenantA, RoleName::AdminTenant);
    $adminB = makeStaff($tenantB, RoleName::AdminTenant);

    bootTenantPanel($adminA, $tenantA);
    Livewire::test(CreateUser::class)->fillForm(studentInput())->call('create')->assertHasNoFormErrors();

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['name' => 'Budi Lagi']))
        ->call('create')
        ->assertHasFormErrors(['username']);

    expect(User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->where('username', 'budi.s')->count())->toBe(1);

    bootTenantPanel($adminB, $tenantB);
    Livewire::test(CreateUser::class)
        ->fillForm(studentInput())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->withoutGlobalScope('tenant')->where('username', 'budi.s')->count())->toBe(2);
});

it('keeps user lists inside the tenant and inside the role scope', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a', 'name' => 'Tenant A']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b', 'name' => 'Tenant B']);
    $adminA = makeStaff($tenantA, RoleName::AdminTenant, ['name' => 'Admin A']);
    $otherAdmin = makeStaff($tenantA, RoleName::AdminTenant, ['name' => 'Admin Lain', 'email' => 'admin.lain@ktn.test']);
    $guru = makeStaff($tenantA, RoleName::Guru, ['name' => 'Guru A']);
    $kurikulum = makeStaff($tenantA, RoleName::Kurikulum, ['name' => 'Kurikulum A']);
    $mentor = makeStaff($tenantA, RoleName::Mentor, ['name' => 'Mentor A']);
    $budi = User::factory()->student()->withRole(RoleName::Siswa)->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Budi Santoso',
        'username' => 'budi.s',
    ]);
    $siti = User::factory()->student()->withRole(RoleName::Siswa)->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Siti Aminah',
        'username' => 'siti.a',
    ]);
    $asing = User::factory()->student()->withRole(RoleName::Siswa)->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Siswa Asing',
        'username' => 'asing.s',
    ]);

    app(TenantUserManager::class)->update($adminA, $budi, [
        'name' => 'Budi Santoso',
        'role' => RoleName::Siswa->value,
        'username' => 'budi.s',
        'email' => null,
        'is_active' => true,
        'mentor_ids' => [$mentor->id],
    ]);

    bootTenantPanel($adminA, $tenantA);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$otherAdmin, $guru, $budi, $siti, $mentor])
        ->assertCanNotSeeTableRecords([$asing])
        ->filterTable('role', RoleName::Siswa->value)
        ->assertCanSeeTableRecords([$budi, $siti])
        ->assertCanNotSeeTableRecords([$guru]);

    $this->actingAs($adminA)->get('/tenant-a/admin/users')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Siswa Asing');
    $this->actingAs($adminA)->get('/tenant-a/admin/users/'.$asing->id.'/edit')->assertNotFound();
    $this->actingAs($adminA)->get('/tenant-b/admin/users')->assertForbidden();
    $this->actingAs($adminA)->get('/tenant-a/admin/users/'.$otherAdmin->id.'/edit')->assertForbidden();

    bootTenantPanel($mentor, $tenantA);
    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$budi])
        ->assertCanNotSeeTableRecords([$siti, $guru, $asing]);

    expect($mentor->fresh()->mentees()->pluck('users.id')->all())->toBe([$budi->id]);

    TenantContext::set($tenantB);
    expect($mentor->mentees()->pluck('users.id')->all())->toBe([]);

    TenantContext::set($tenantA);
    bootTenantPanel($guru, $tenantA);
    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$kurikulum])
        ->assertCanNotSeeTableRecords([$budi, $siti, $adminA]);

    bootTenantPanel($kurikulum, $tenantA);
    $this->actingAs($kurikulum)->get('/tenant-a/admin/users/create')->assertForbidden();
    $this->actingAs($kurikulum)->get('/tenant-a/admin/users')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Admin A');

    $student = User::factory()->student()->withRole(RoleName::Siswa)->create([
        'tenant_id' => $tenantA->id,
        'username' => 'dodi.s',
    ]);
    $this->actingAs($student)->get('/tenant-a/admin/users')->assertForbidden();
});

it('blocks super admin and admin-tenant roles from the user form', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    bootTenantPanel($admin, $tenant);
    $before = User::query()->withoutGlobalScope('tenant')->count();

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput([
            'account_kind' => 'staf',
            'role' => RoleName::SuperAdmin->value,
            'email' => 'super.palsu@ktn.test',
            'username' => null,
        ]))
        ->call('create')
        ->assertHasFormErrors(['role']);

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput([
            'account_kind' => 'staf',
            'role' => RoleName::AdminTenant->value,
            'email' => 'admin.palsu@ktn.test',
            'username' => null,
        ]))
        ->call('create')
        ->assertHasFormErrors(['role']);

    expect(User::query()->withoutGlobalScope('tenant')->count())->toBe($before)
        ->and(User::query()->withoutGlobalScope('tenant')->where('email', 'super.palsu@ktn.test')->exists())->toBeFalse();
});

it('enforces the plan student limit, including freepass, and ignores inactive students', function () {
    $plan = Plan::factory()->create(['student_limit' => 1, 'is_freepass' => false]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id, 'slug' => 'bimbel-ktn', 'is_freepass' => false]);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    $quota = app(StudentQuota::class);

    expect($quota->limit($tenant))->toBe(1)
        ->and($quota->used($tenant))->toBe(0);

    bootTenantPanel($admin, $tenant);

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['is_active' => false, 'username' => 'non.aktif']))
        ->call('create')
        ->assertHasNoFormErrors();

    expect($quota->used($tenant))->toBe(0);

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput())
        ->call('create')
        ->assertHasNoFormErrors();

    expect($quota->used($tenant))->toBe(1)
        ->and($quota->usageLabel($tenant))->toBe('Siswa aktif: 1/1. Kuota hampir penuh.');

    $this->get('/bimbel-ktn/admin/users')->assertOk()->assertSee('Siswa aktif: 1/1.')->assertSee('Kuota hampir penuh.');

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['name' => 'Siti Aminah', 'username' => 'siti.a']))
        ->call('create')
        ->assertHasFormErrors([
            'is_active' => 'Kuota siswa aktif pada paket ini sudah penuh (1/1). Tidak ada data yang disimpan. Nonaktifkan siswa lain atau naikkan batas paket.',
        ]);

    expect(User::query()->withoutGlobalScope('tenant')->where('username', 'siti.a')->exists())->toBeFalse()
        ->and($quota->blockedMessage($tenant, 1, 1))->toBe('Kuota siswa aktif pada paket ini sudah penuh (1/1). Tidak ada data yang disimpan. Nonaktifkan siswa lain atau naikkan batas paket.');

    $inactive = User::query()->withoutGlobalScope('tenant')->where('username', 'non.aktif')->firstOrFail();

    Livewire::test(EditUser::class, ['record' => $inactive->getKey()])
        ->fillForm([
            'account_kind' => 'siswa',
            'role' => RoleName::Siswa->value,
            'name' => 'Non Aktif',
            'username' => 'non.aktif',
            'email' => null,
            'is_active' => true,
        ])
        ->call('save')
        ->assertHasFormErrors(['is_active']);

    expect($inactive->fresh()->is_active)->toBeFalse();

    $freePlan = Plan::factory()->freepass()->create(['student_limit' => 1]);
    $freeTenant = Tenant::factory()->create([
        'plan_id' => $freePlan->id,
        'is_freepass' => true,
        'slug' => 'bimbel-bebas',
    ]);
    TenantContext::forget();
    $freeAdmin = makeStaff($freeTenant, RoleName::AdminTenant);
    $freeQuota = app(StudentQuota::class);

    expect($freeTenant->fresh()->is_freepass)->toBeTrue()
        ->and($freeQuota->limit($freeTenant))->toBe(1);

    bootTenantPanel($freeAdmin, $freeTenant);

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['username' => 'bebas.satu']))
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateUser::class)
        ->fillForm(studentInput(['username' => 'bebas.dua', 'name' => 'Bebas Dua']))
        ->call('create')
        ->assertHasFormErrors([
            'is_active' => 'Kuota siswa aktif pada paket ini sudah penuh (1/1). Tidak ada data yang disimpan. Nonaktifkan siswa lain atau naikkan batas paket. Status FreePass tidak menambah kuota.',
        ]);

    expect(User::query()->withoutGlobalScope('tenant')->where('username', 'bebas.dua')->exists())->toBeFalse()
        ->and($freeQuota->blockedMessage($freeTenant->fresh(), 1, 1))->toContain('Status FreePass tidak menambah kuota.');

    TenantContext::forget();
    $other = Tenant::factory()->create(['plan_id' => $plan->id]);
    $otherAdmin = makeStaff($other, RoleName::AdminTenant);
    app(TenantUserManager::class)->create($otherAdmin, $other, studentInput(['username' => 'milik.lain']));

    expect($quota->used($tenant->fresh()))->toBe(1)
        ->and($freeQuota->used($other))->toBe(1);
});

it('does not leave a student behind when the quota check fails inside the manager', function () {
    $plan = Plan::factory()->create(['student_limit' => 1]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id]);
    $admin = makeStaff($tenant, RoleName::AdminTenant);
    $manager = app(TenantUserManager::class);

    $manager->create($admin, $tenant, studentInput());

    expect(fn () => $manager->create($admin, $tenant, studentInput([
        'name' => 'Siti',
        'username' => 'siti.a',
    ])))->toThrow(ValidationException::class);

    expect(User::query()->withoutGlobalScope('tenant')->where('username', 'siti.a')->exists())->toBeFalse();
});
