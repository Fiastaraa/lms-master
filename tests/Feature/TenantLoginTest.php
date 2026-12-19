<?php

use App\Auth\LoginMessages;
use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantDestination;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('lets a student without email sign in with a username', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Budi Santoso',
        'username' => 'budi.s',
        'email' => null,
        'password' => 'password',
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'Budi.S',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    $this->assertAuthenticatedAs($student);

    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Halo, Budi Santoso')
        ->assertSee('Siswa')
        ->assertSee('Keluar');

    expect($student->fresh()->last_login_at)->not->toBeNull()
        ->and($student->fresh()->email)->toBeNull();
});

it('lets staff sign in with an email and logs them out', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $staff = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Guru Satu',
        'username' => null,
        'email' => 'guru@ktn.test',
        'password' => 'password',
    ]);
    $staff->assignTenantRole(RoleName::Guru);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'Guru@Ktn.test',
        'password' => 'password',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));

    expect(app(TenantDestination::class)->panelUrl($tenant))->toContain('/bimbel-ktn/admin');

    $this->assertAuthenticatedAs($staff);

    $this->post(route('tenant.logout', $tenant))
        ->assertRedirect(route('tenant.login', $tenant));

    $this->assertGuest();
});

it('does not authenticate the same username on another tenant', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $studentA = User::factory()->student()->create([
        'tenant_id' => $tenantA->id,
        'username' => 'budi.s',
        'password' => 'password-a',
    ]);
    $studentB = User::factory()->student()->create([
        'tenant_id' => $tenantB->id,
        'username' => 'budi.s',
        'password' => 'password-b',
    ]);

    $this->post(route('tenant.login.store', $tenantB), [
        'login' => 'budi.s',
        'password' => 'password-a',
    ])->assertSessionHasErrors(['login' => LoginMessages::INVALID]);

    $this->assertGuest();

    $this->post(route('tenant.login.store', $tenantA), [
        'login' => 'budi.s',
        'password' => 'password-a',
    ])->assertRedirect(route('tenant.home', $tenantA));

    $this->assertAuthenticatedAs($studentA);
    expect($studentB->is($studentA))->toBeFalse();
});

it('rejects an inactive user with a clear message', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'password' => 'password',
        'is_active' => false,
    ]);

    $this->from(route('tenant.login', $tenant))
        ->post(route('tenant.login.store', $tenant), [
            'login' => 'budi.s',
            'password' => 'password',
        ])->assertRedirect(route('tenant.login', $tenant))
        ->assertSessionHasErrors(['login' => LoginMessages::INACTIVE_USER]);

    $this->assertGuest();
});

it('rejects every user when the tenant is inactive', function () {
    $tenant = Tenant::factory()->inactive()->create();
    User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'admin.tenant@ktn.test',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'admin.tenant@ktn.test',
        'password' => 'password',
    ])->assertSessionHasErrors(['login' => LoginMessages::INACTIVE_TENANT]);

    $this->assertGuest();
});

it('blocks a non-freepass tenant after the grace date and still allows the grace day', function () {
    $blocked = Tenant::factory()->create([
        'grace_ends_at' => today()->subDay(),
        'subscription_ends_at' => today()->subMonths(4),
    ]);
    User::factory()->student()->create([
        'tenant_id' => $blocked->id,
        'username' => 'budi.s',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $blocked), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);
    $this->assertGuest();

    $inGrace = Tenant::factory()->create([
        'slug' => 'masih-tenggang',
        'grace_ends_at' => today(),
        'subscription_ends_at' => today()->subDay(),
    ]);
    User::factory()->student()->create([
        'tenant_id' => $inGrace->id,
        'username' => 'siswa_012',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $inGrace), [
        'login' => 'siswa_012',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $inGrace));
});

it('does not block on subscription end alone and never blocks freepass for dates', function () {
    $waitingForGrace = Tenant::factory()->create([
        'subscription_ends_at' => today()->subMonth(),
        'grace_ends_at' => null,
    ]);
    $student = User::factory()->student()->create([
        'tenant_id' => $waitingForGrace->id,
        'username' => 'budi.s',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $waitingForGrace), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $waitingForGrace));
    $this->assertAuthenticatedAs($student);
    auth()->logout();

    $freepass = Tenant::factory()->freepass()->create([
        'slug' => 'bebas-biaya',
    ]);
    $freepass->forceFill([
        'grace_ends_at' => today()->subYear(),
        'subscription_ends_at' => today()->subYear(),
    ])->saveQuietly();
    User::factory()->student()->create([
        'tenant_id' => $freepass->id,
        'username' => 'siswa_012',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $freepass), [
        'login' => 'siswa_012',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $freepass));
});

it('still blocks an inactive freepass tenant', function () {
    $tenant = Tenant::factory()->freepass()->inactive()->create();
    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'password' => 'password',
    ]);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertSessionHasErrors(['login' => LoginMessages::INACTIVE_TENANT]);

    $this->assertGuest();
});

it('rate limits failed tenant logins per identifier', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'password' => 'password',
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('tenant.login.store', $tenant), [
            'login' => 'Budi.S',
            'password' => 'salah',
        ])->assertSessionHasErrors(['login' => LoginMessages::INVALID]);
    }

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertSessionHasErrors('login');

    expect(session('errors')->first('login'))->toContain('Terlalu banyak percobaan masuk');
    $this->assertGuest();
});

it('clears the login limiter after a successful sign in', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'password' => 'password',
    ]);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->post(route('tenant.login.store', $tenant), [
            'login' => 'budi.s',
            'password' => 'salah',
        ]);
    }

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    auth()->logout();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'budi.s',
        'password' => 'salah-lagi',
    ])->assertSessionHasErrors(['login' => LoginMessages::INVALID]);
});

it('sends guests to the tenant login and keeps another tenant session out', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenantA->id,
        'username' => 'budi.s',
    ]);

    $this->get(route('tenant.home', $tenantA))
        ->assertRedirect(route('tenant.login', $tenantA));

    $this->actingAs($student)
        ->get(route('tenant.home', $tenantB))
        ->assertForbidden();

    $this->assertAuthenticatedAs($student);
});

it('drops an inactive session back to login with a clear message', function () {
    $tenant = Tenant::factory()->create();
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
    ]);

    $student->update(['is_active' => false]);

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertRedirect(route('tenant.login', $tenant))
        ->assertSessionHasErrors(['login' => LoginMessages::INACTIVE_USER]);

    $this->assertGuest();
});

it('shows the tenant login page', function () {
    $tenant = Tenant::factory()->create(['name' => 'Bimbel KTN', 'slug' => 'bimbel-ktn']);

    $this->get(route('tenant.login', $tenant))
        ->assertOk()
        ->assertSee('Masuk')
        ->assertSee('Username atau email')
        ->assertSee('Bimbel KTN')
        ->assertSee('Lupa kata sandi');
});
