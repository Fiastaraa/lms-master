<?php

use App\Auth\LoginMessages;
use App\Authorization\RoleName;
use App\Filament\App\Pages\Branding;
use App\Filament\App\Pages\Profile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantDestination;
use App\Tenancy\TenantLogo;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function panelStaff(Tenant $tenant, RoleName $role, array $overrides = []): User
{
    $user = User::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'email' => $role->value.'-'.$tenant->slug.'@ktn.test',
        'password' => 'password',
    ], $overrides));
    $user->assignTenantRole($role);

    return $user;
}

function navigationLabels(): array
{
    return collect(filament()->getNavigation())
        ->flatMap(fn ($group) => $group->getItems())
        ->map(fn ($item): string => (string) $item->getLabel())
        ->values()
        ->all();
}

it('sends guests from the tenant panel to the tenant login', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);

    $this->get('/bimbel-ktn/admin')
        ->assertRedirect(route('tenant.login', $tenant));
});

it('shows the tenant name, logo, and admin tenant menus', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel KTN',
        'slug' => 'bimbel-ktn',
        'primary_color' => '#123456',
        'secondary_color' => '#654321',
    ]);
    $logo = TenantLogo::directory($tenant).'/logo.png';
    Storage::disk('public')->put($logo, 'logo');
    $tenant->update(['logo_path' => $logo]);
    $admin = panelStaff($tenant, RoleName::AdminTenant, ['name' => 'Admin KTN']);

    $this->actingAs($admin)
        ->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('Bimbel KTN')
        ->assertSee($logo)
        ->assertSee('#123456')
        ->assertSee('Pengaturan')
        ->assertSee('Paket')
        ->assertSee('Profil');

    $this->actingAs($admin)->get('/bimbel-ktn/admin/branding')->assertOk();
    $this->actingAs($admin)->get('/bimbel-ktn/admin/plan')->assertOk()->assertSee($tenant->plan->name);

    $this->actingAs($admin);
    setPermissionsTeamId($tenant->id);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);

    expect(navigationLabels())->toContain('Pengaturan', 'Paket', 'Profil');
});

it('hides branding and plan from staff roles that cannot manage them', function (RoleName $role) {
    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel KTN',
        'slug' => 'bimbel-ktn',
    ]);
    $user = panelStaff($tenant, $role);

    $this->actingAs($user)
        ->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('Bimbel KTN')
        ->assertSee('Profil')
        ->assertDontSee('Pengaturan')
        ->assertDontSee('Paket');

    $this->actingAs($user)->get('/bimbel-ktn/admin/branding')->assertForbidden();
    $this->actingAs($user)->get('/bimbel-ktn/admin/plan')->assertForbidden();

    $this->actingAs($user);
    setPermissionsTeamId($tenant->id);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);
    $labels = navigationLabels();

    expect($labels)->toContain('Profil')
        ->and($labels)->not->toContain('Pengaturan')
        ->and($labels)->not->toContain('Paket');
})->with([
    RoleName::Guru,
    RoleName::Kurikulum,
    RoleName::Mentor,
]);

it('keeps students out of the tenant panel', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    $this->actingAs($student)->get('/bimbel-ktn/admin')->assertForbidden();
});

it('blocks a user from opening another tenant panel', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a', 'name' => 'Tenant A']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b', 'name' => 'Tenant B']);
    $adminA = panelStaff($tenantA, RoleName::AdminTenant);
    $guruB = panelStaff($tenantB, RoleName::Guru);

    $this->actingAs($adminA)
        ->get('/tenant-b/admin')
        ->assertForbidden();

    $this->actingAs($adminA)
        ->get('/tenant-b/admin/branding')
        ->assertForbidden();

    $this->flushSession();
    $this->actingAs($guruB)
        ->get('/tenant-a/admin')
        ->assertForbidden();

    $this->flushSession();
    $this->actingAs($adminA)
        ->get('/tenant-a/admin')
        ->assertOk()
        ->assertSee('Tenant A')
        ->assertDontSee('Tenant B');
});

it('sends a blocked tenant session back to login with the existing message', function () {
    $tenant = Tenant::factory()->create([
        'slug' => 'masa-habis',
        'grace_ends_at' => today()->subDay(),
    ]);
    $admin = panelStaff($tenant, RoleName::AdminTenant);

    $this->actingAs($admin)
        ->get('/masa-habis/admin')
        ->assertRedirect(route('tenant.login', $tenant))
        ->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);

    $this->assertGuest();
});

it('lets an admin tenant update branding and a staff member change their password', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create([
        'slug' => 'bimbel-ktn',
        'primary_color' => '#111111',
        'secondary_color' => '#222222',
    ]);
    $admin = panelStaff($tenant, RoleName::AdminTenant, [
        'name' => 'Nama Lama',
        'email' => 'admin@ktn.test',
        'password' => 'password-lama',
    ]);

    $this->actingAs($admin);
    setPermissionsTeamId($tenant->id);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);

    Livewire::test(Branding::class)
        ->fillForm([
            'logo_path' => UploadedFile::fake()->image('baru.png', 32, 32),
            'primary_color' => '#ABCDEF',
            'secondary_color' => '#123456',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $tenant->refresh();

    expect($tenant->primary_color)->toBe('#ABCDEF')
        ->and($tenant->secondary_color)->toBe('#123456')
        ->and($tenant->logo_path)->not->toBeNull();

    Storage::disk('public')->assertExists($tenant->logo_path);

    Livewire::test(Profile::class)
        ->fillForm([
            'name' => 'Nama Baru',
            'email' => 'admin@ktn.test',
            'password' => 'password-baru',
            'passwordConfirmation' => 'password-baru',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $admin->refresh();

    expect($admin->name)->toBe('Nama Baru')
        ->and(Hash::check('password-baru', $admin->password))->toBeTrue();

    $this->actingAs($admin)
        ->get(app(TenantDestination::class)->panelUrl($tenant))
        ->assertOk();
});

it('keeps a staff member on the simple home page only when they are a student', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'name' => 'Budi Santoso',
    ]);
    $student->assignTenantRole(RoleName::Siswa);
    $guru = panelStaff($tenant, RoleName::Guru);

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Halo, Budi Santoso')
        ->assertSee('Halaman belajar menyusul');

    $this->flushSession();
    $this->actingAs($guru)
        ->get(route('tenant.home', $tenant))
        ->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));
});
