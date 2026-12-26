<?php

use App\Authorization\RoleName;
use App\Filament\Auth\Login;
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

function parallelTenantAdmin(Tenant $tenant): User
{
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Admin KTN',
        'email' => 'preview-admin@bimbel-ktn.test',
        'password' => 'password',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);

    return $admin;
}

function parallelStudent(Tenant $tenant): User
{
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Demo Siswa',
        'username' => 'demo.siswa',
        'password' => 'password',
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    return $student;
}

function parallelSuperAdmin(): User
{
    return User::factory()->superAdmin()->create([
        'email' => 'admin@lms-master.test',
        'password' => 'password',
    ]);
}

it('shows the super login page when a tenant admin is already signed in', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'name' => 'Bimbel KTN']);
    $admin = parallelTenantAdmin($tenant);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));

    $this->assertAuthenticatedAs($admin, 'web');
    $this->assertGuest('super');

    $this->get('/super/login')
        ->assertOk()
        ->assertSee('Masuk')
        ->assertDontSee('Akses tidak diizinkan');

    $this->get('/super')
        ->assertRedirect('/super/login')
        ->assertDontSee('Akses tidak diizinkan');

    $this->get('/bimbel-ktn/admin')->assertOk()->assertSee('Bimbel KTN');
});

it('shows the super login page when a tenant student is already signed in', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = parallelStudent($tenant);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'demo.siswa',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    $this->assertAuthenticatedAs($student, 'web');

    $this->get('/super/login')
        ->assertOk()
        ->assertSee('Masuk')
        ->assertDontSee('Akses tidak diizinkan');

    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Halo, Demo Siswa');
});

it('keeps super admin and tenant admin sessions active together', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'name' => 'Bimbel KTN']);
    $admin = parallelTenantAdmin($tenant);
    $super = parallelSuperAdmin();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));

    Filament::setCurrentPanel(Filament::getPanel('super'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'admin@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($admin, 'web');
    $this->assertAuthenticatedAs($super, 'super');

    $this->get('/super')
        ->assertOk()
        ->assertSee('LMS Master')
        ->assertDontSee('Akses tidak diizinkan');

    $this->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('Bimbel KTN')
        ->assertDontSee('Akses tidak diizinkan');
});

it('keeps super admin and student sessions active together', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = parallelStudent($tenant);
    $super = parallelSuperAdmin();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'demo.siswa',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    Filament::setCurrentPanel(Filament::getPanel('super'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'admin@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($student, 'web');
    $this->assertAuthenticatedAs($super, 'super');

    $this->get('/super')->assertOk()->assertDontSee('Akses tidak diizinkan');
    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Halo, Demo Siswa');
});

it('does not log out the tenant session when super admin logs out', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'name' => 'Bimbel KTN']);
    $admin = parallelTenantAdmin($tenant);
    $super = parallelSuperAdmin();

    $this->actingAs($admin, 'web');
    $this->actingAs($super, 'super');

    $this->post('/super/logout')->assertRedirect('/super/login');

    $this->assertGuest('super');
    $this->assertAuthenticatedAs($admin, 'web');

    $this->get('/bimbel-ktn/admin')->assertOk()->assertSee('Bimbel KTN');
    $this->get('/super')->assertRedirect('/super/login');
});

it('does not log out the super admin session when a tenant user logs out', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'name' => 'Bimbel KTN']);
    $admin = parallelTenantAdmin($tenant);
    $super = parallelSuperAdmin();

    $this->actingAs($admin, 'web');
    $this->actingAs($super, 'super');

    $this->post(route('tenant.logout', $tenant))
        ->assertRedirect(route('tenant.login', $tenant));

    $this->assertGuest('web');
    $this->assertAuthenticatedAs($super, 'super');

    $this->get('/super')->assertOk()->assertSee('LMS Master');
    $this->get('/bimbel-ktn/admin')->assertRedirect(route('tenant.login', $tenant));
});

it('does not log out the super admin session when a student logs out', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = parallelStudent($tenant);
    $super = parallelSuperAdmin();

    $this->actingAs($student, 'web');
    $this->actingAs($super, 'super');

    $this->post(route('tenant.logout', $tenant))
        ->assertRedirect(route('tenant.login', $tenant));

    $this->assertGuest('web');
    $this->assertAuthenticatedAs($super, 'super');

    $this->get('/super')->assertOk();
    $this->get(route('tenant.home', $tenant))->assertRedirect(route('tenant.login', $tenant));
});

it('still enforces tenant isolation and super admin rbac while both sessions are active', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'name' => 'Bimbel KTN']);
    $other = Tenant::factory()->create(['slug' => 'bimbel-lain', 'name' => 'Bimbel Lain']);
    $admin = parallelTenantAdmin($tenant);
    $super = parallelSuperAdmin();

    $this->actingAs($admin, 'web');
    $this->actingAs($super, 'super');

    $this->get('/bimbel-ktn/admin/users')->assertOk()->assertSee('Admin KTN');
    $this->get('/bimbel-lain/admin')->assertForbidden();
    $this->get('/super/tenants')->assertOk()->assertSee('Bimbel KTN')->assertSee('Bimbel Lain');

    setPermissionsTeamId(0);
    expect($super->fresh()->hasRole(RoleName::SuperAdmin->value))->toBeTrue();

    setPermissionsTeamId($tenant->id);
    expect($admin->fresh()->hasRole(RoleName::AdminTenant->value))->toBeTrue()
        ->and($admin->fresh()->can('user.staff.create'))->toBeTrue();

    expect($other->slug)->toBe('bimbel-lain');
});
