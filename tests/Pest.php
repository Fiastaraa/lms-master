<?php

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Redirector;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        TenantContext::forget();
        setPermissionsTeamId(null);
        auth()->shouldUse('web');
    })
    ->in('Feature');

/**
 * @param  array<string, mixed>  $overrides
 */
function actingAsTenantUser(RoleName|string $role, ?Tenant $tenant = null, array $overrides = []): User
{
    $role = $role instanceof RoleName ? $role : RoleName::from($role);

    test()->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    $tenant ??= Tenant::factory()->create();

    $factory = User::factory();

    if ($role === RoleName::Siswa) {
        $factory = $factory->student();
    }

    $attributes = [
        'tenant_id' => $tenant->id,
        'password' => 'password',
    ];

    if ($role !== RoleName::Siswa) {
        $attributes['email'] = $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('###').'@ktn.test';
    }

    $user = $factory->create(array_merge($attributes, $overrides));
    $user->assignTenantRole($role);

    test()->flushSession();
    app()->instance('redirect', new Redirector(app('url')));
    test()->actingAs($user, 'web');
    setPermissionsTeamId($tenant->id);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);
    TenantContext::set($tenant);

    return $user->fresh() ?? $user;
}

function actingAsSuperAdmin(?User $admin = null): User
{
    $admin ??= User::factory()->superAdmin()->create();

    test()->actingAs($admin, 'super');
    setPermissionsTeamId(0);
    Filament::setCurrentPanel(Filament::getPanel('super'));

    return $admin;
}
