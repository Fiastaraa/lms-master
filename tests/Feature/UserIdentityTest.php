<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

it('allows the same username in different tenants', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    User::factory()->student()->create([
        'tenant_id' => $tenantA->id,
        'username' => 'siswa01',
    ]);

    $other = User::factory()->student()->create([
        'tenant_id' => $tenantB->id,
        'username' => 'Siswa01',
    ]);

    expect($other->username)->toBe('siswa01')
        ->and(User::query()->where('username', 'siswa01')->count())->toBe(2);
});

it('rejects a duplicate username inside one tenant', function () {
    $tenant = Tenant::factory()->create();

    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'siswa01',
    ]);

    expect(fn () => User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => ' siswa01 ',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('allows several students without an email in the same tenant', function () {
    $tenant = Tenant::factory()->create();

    $first = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'siswa01',
        'email' => '',
    ]);
    $second = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'siswa02',
        'email' => null,
    ]);

    expect($first->email)->toBeNull()
        ->and($second->email)->toBeNull()
        ->and(User::query()->where('tenant_id', $tenant->id)->whereNull('email')->count())->toBe(2);
});

it('allows several staff accounts without a username in the same tenant', function () {
    $tenant = Tenant::factory()->create();

    User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => null,
        'email' => 'guru.satu@ktn.test',
    ]);
    User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => '   ',
        'email' => 'guru.dua@ktn.test',
    ]);

    expect(User::query()->where('tenant_id', $tenant->id)->whereNull('username')->count())->toBe(2);
});

it('rejects a duplicate email inside one tenant and allows it in another', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    User::factory()->create([
        'tenant_id' => $tenantA->id,
        'email' => 'Guru@Ktn.test',
    ]);

    $otherTenant = User::factory()->create([
        'tenant_id' => $tenantB->id,
        'email' => 'guru@ktn.test',
    ]);

    expect($otherTenant->email)->toBe('guru@ktn.test')
        ->and(fn () => User::factory()->create([
            'tenant_id' => $tenantA->id,
            'email' => 'guru@ktn.test',
        ]))->toThrow(UniqueConstraintViolationException::class);
});

it('rejects duplicate super admin emails', function () {
    User::factory()->superAdmin()->create(['email' => 'owner@lms.test']);

    expect(fn () => User::factory()->superAdmin()->create([
        'email' => 'Owner@Lms.test',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('updates a user after the generated email key is stored', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'siswa01',
    ]);

    $user->update([
        'name' => 'Nama Baru',
        'email' => 'Siswa@Ktn.test',
    ]);

    $fresh = $user->fresh();

    expect($fresh->name)->toBe('Nama Baru')
        ->and($fresh->email)->toBe('siswa@ktn.test');
});
