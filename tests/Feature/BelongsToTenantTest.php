<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;

it('filters tenant-owned records to the active tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    TenantContext::set($tenantA);

    expect(User::query()->pluck('id')->all())->toBe([$userA->id])
        ->and(User::query()->find($userB->id))->toBeNull()
        ->and(User::query()->withoutGlobalScope('tenant')->find($userB->id)?->is($userB))->toBeTrue();
});

it('fills tenant_id when a record is created inside a tenant context', function () {
    $tenant = Tenant::factory()->create();
    TenantContext::set($tenant);

    $user = User::query()->create([
        'name' => 'Siswa Satu',
        'username' => 'siswa01',
        'email' => null,
        'password' => 'password',
    ]);

    expect($user->tenant_id)->toBe($tenant->id)
        ->and($user->email)->toBeNull()
        ->and($user->username)->toBe('siswa01');
});

it('does not overwrite an explicit tenant_id', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    TenantContext::set($tenantA);

    $user = User::query()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Staf B',
        'email' => 'staf@b.test',
        'password' => 'password',
    ]);

    expect($user->tenant_id)->toBe($tenantB->id);
});

it('does not filter or assign a tenant when no tenant is active', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    $platformUser = User::query()->create([
        'name' => 'Platform',
        'email' => 'platform@lms.test',
        'password' => 'password',
    ]);

    expect(currentTenant())->toBeNull()
        ->and($platformUser->tenant_id)->toBeNull()
        ->and(User::query()->whereKey([$first->id, $second->id, $platformUser->id])->count())->toBe(3);
});

it('exposes the active tenant from currentTenant()', function () {
    $tenant = Tenant::factory()->create();

    expect(currentTenant())->toBeNull();

    TenantContext::set($tenant);

    expect(currentTenant()?->is($tenant))->toBeTrue();

    TenantContext::forget();

    expect(currentTenant())->toBeNull();
});
