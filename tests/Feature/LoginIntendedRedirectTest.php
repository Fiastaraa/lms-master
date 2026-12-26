<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Filament\Auth\Login;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantDestination;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function intendedMember(Tenant $tenant, RoleName $role, array $overrides = []): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create(array_merge([
        'tenant_id' => $tenant->id,
        'password' => 'password',
        'username' => $role === RoleName::Siswa ? 'siswa_'.$tenant->id.'_'.fake()->unique()->numerify('####') : null,
        'email' => $role === RoleName::Siswa ? null : $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('###').'@ktn.test',
    ], $overrides));
    $user->assignTenantRole($role);

    return $user->fresh() ?? $user;
}

function loginIdentifier(User $user): string
{
    return (string) ($user->username ?: $user->email);
}

it('returns a student to the course they opened before login', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = intendedMember($tenant, RoleName::Siswa, [
        'name' => 'Budi Santoso',
        'username' => 'budi.s',
    ]);
    $course = Course::factory()->forTenant($tenant)->published()->create([
        'title' => 'Matematika Intended',
    ]);
    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $courseUrl = route('tenant.courses.show', [$tenant, $course]);

    $this->get($courseUrl)->assertRedirect(route('tenant.login', $tenant));

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertRedirect($courseUrl);

    $this->get($courseUrl)
        ->assertOk()
        ->assertSee('Matematika Intended')
        ->assertDontSee('Akses tidak diizinkan');
});

it('returns a tenant admin to the users page they opened before login', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = intendedMember($tenant, RoleName::AdminTenant, [
        'email' => 'admin.intended@ktn.test',
    ]);
    intendedMember($tenant, RoleName::Siswa, [
        'name' => 'Siswa Filter',
        'username' => 'siswa.filter',
    ]);

    $usersUrl = url('/bimbel-ktn/admin/users?tableFilters[role][value]=guru');

    $this->get($usersUrl)->assertRedirect(route('tenant.login', $tenant));

    $login = $this->post(route('tenant.login.store', $tenant), [
        'login' => $admin->email,
        'password' => 'password',
    ]);

    $login->assertRedirect();
    expect($login->headers->get('Location'))
        ->toContain('/bimbel-ktn/admin/users')
        ->toContain('tableFilters');

    $this->get($login->headers->get('Location'))
        ->assertOk()
        ->assertDontSee('Akses tidak diizinkan');
});

it('does not send a later student login to a leftover admin users url', function (RoleName $role) {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $user = intendedMember($tenant, $role, $role === RoleName::Siswa
        ? ['username' => 'siswa.lintas', 'name' => 'Siswa Lintas']
        : ['email' => $role->value.'.lintas@ktn.test']);

    $usersUrl = url('/bimbel-ktn/admin/users?tableFilters[role][value]=guru');

    $this->get($usersUrl)->assertRedirect(route('tenant.login', $tenant));

    $login = $this->post(route('tenant.login.store', $tenant), [
        'login' => loginIdentifier($user),
        'password' => 'password',
    ]);

    if ($role === RoleName::Siswa) {
        $login->assertRedirect(route('tenant.home', $tenant));
    } else {
        $login->assertRedirect();
    }

    $this->get($login->headers->get('Location'))
        ->assertOk()
        ->assertDontSee('Akses tidak diizinkan');
})->with([
    RoleName::Siswa,
    RoleName::Guru,
    RoleName::Mentor,
]);

it('sends staff to the tenant dashboard when the intended admin page is forbidden', function (RoleName $role) {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $user = intendedMember($tenant, $role, [
        'email' => $role->value.'.branding@ktn.test',
    ]);

    $this->get('/bimbel-ktn/admin/branding')->assertRedirect(route('tenant.login', $tenant));

    $this->post(route('tenant.login.store', $tenant), [
        'login' => $user->email,
        'password' => 'password',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));

    $this->get(app(TenantDestination::class)->panelUrl($tenant))
        ->assertOk()
        ->assertDontSee('Akses tidak diizinkan');
})->with([
    RoleName::Guru,
    RoleName::Mentor,
    RoleName::Kurikulum,
]);

it('keeps a student on their own tenant home when the intended url belongs to another tenant', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $student = intendedMember($tenantA, RoleName::Siswa, [
        'username' => 'siswa.a',
        'name' => 'Siswa A',
    ]);
    $courseB = Course::factory()->forTenant($tenantB)->published()->create([
        'title' => 'Kursus Tenant B',
        'status' => CourseStatus::Published,
    ]);

    $this->get(route('tenant.courses.show', [$tenantB, $courseB]))
        ->assertRedirect(route('tenant.login', $tenantB));

    $this->post(route('tenant.login.store', $tenantA), [
        'login' => 'siswa.a',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenantA));

    $this->get(route('tenant.home', $tenantA))
        ->assertOk()
        ->assertSee('Halo, Siswa A')
        ->assertDontSee('Akses tidak diizinkan');
});

it('keeps staff on their own tenant dashboard when the intended url belongs to another tenant', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $adminB = intendedMember($tenantB, RoleName::AdminTenant, [
        'email' => 'admin.b@ktn.test',
    ]);

    $this->get('/tenant-a/admin/users')->assertRedirect(route('tenant.login', $tenantA));

    $this->post(route('tenant.login.store', $tenantB), [
        'login' => $adminB->email,
        'password' => 'password',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenantB));

    $this->get(app(TenantDestination::class)->panelUrl($tenantB))
        ->assertOk()
        ->assertDontSee('Akses tidak diizinkan');
});

it('returns a super admin to the platform page they opened before login', function () {
    $admin = User::factory()->superAdmin()->create([
        'email' => 'owner.intended@lms-master.test',
        'password' => 'password',
    ]);

    $this->get('/super/tenants')->assertRedirect('/super/login');

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'owner.intended@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/super/tenants'));

    $this->assertAuthenticatedAs($admin, 'super');

    $this->get('/super/tenants')
        ->assertOk()
        ->assertDontSee('Akses tidak diizinkan');
});

it('does not send a super admin to a leftover tenant admin url', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    User::factory()->superAdmin()->create([
        'email' => 'owner.lintas@lms-master.test',
        'password' => 'password',
    ]);

    $this->get('/bimbel-ktn/admin/users')->assertRedirect(route('tenant.login', $tenant));
    $this->get('/super/login')->assertOk();
    Filament::setCurrentPanel(Filament::getPanel('super'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'owner.lintas@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/super'));
});
