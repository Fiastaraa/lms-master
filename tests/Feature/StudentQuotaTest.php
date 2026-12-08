<?php

use App\Authorization\RoleName;
use App\Filament\App\Widgets\StudentQuotaWidget;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Quota\StudentQuota;
use App\Users\TenantUserManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('allows up to the plan limit and rejects one more, including a limit other than 500', function () {
    $plan = Plan::factory()->create(['student_limit' => 3]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id, 'is_freepass' => false]);
    $admin = courseMember($tenant, RoleName::AdminTenant);
    $quota = app(StudentQuota::class);
    $manager = app(TenantUserManager::class);

    expect($quota->limit($tenant))->toBe(3)
        ->and($quota->limit($tenant))->not->toBe(500)
        ->and($quota->canAddStudents($tenant, 2))->toBeTrue()
        ->and($quota->canAddStudents($tenant, 3))->toBeTrue()
        ->and($quota->canAddStudents($tenant, 4))->toBeFalse()
        ->and($quota->isNearLimit($tenant))->toBeFalse();

    foreach (['satu.a', 'dua.a'] as $username) {
        $manager->create($admin, $tenant, studentInput([
            'username' => $username,
            'name' => $username,
        ]));
    }

    expect($quota->used($tenant))->toBe(2)
        ->and($quota->canAddStudents($tenant, 1))->toBeTrue()
        ->and($quota->usageLabel($tenant))->toBe('Siswa aktif: 2/3.');

    $manager->create($admin, $tenant, studentInput([
        'username' => 'tiga.a',
        'name' => 'Tiga',
    ]));

    expect($quota->used($tenant))->toBe(3)
        ->and($quota->canAddStudents($tenant, 1))->toBeFalse()
        ->and($quota->isNearLimit($tenant))->toBeTrue()
        ->and($quota->usageLabel($tenant))->toBe('Siswa aktif: 3/3. Kuota hampir penuh.');

    expect(fn () => $manager->create($admin, $tenant, studentInput([
        'username' => 'empat.a',
        'name' => 'Empat',
    ])))->toThrow(ValidationException::class);

    expect(User::query()->where('username', 'empat.a')->exists())->toBeFalse();

    $inactive = $manager->create($admin, $tenant, studentInput([
        'username' => 'non.aktif',
        'name' => 'Non Aktif',
        'is_active' => false,
    ]));

    expect($quota->used($tenant))->toBe(3)
        ->and($inactive->user->is_active)->toBeFalse();

    expect(fn () => $manager->update($admin, $inactive->user, [
        'role' => RoleName::Siswa->value,
        'name' => 'Non Aktif',
        'username' => 'non.aktif',
        'email' => null,
        'is_active' => true,
    ]))->toThrow(ValidationException::class);

    expect($inactive->user->fresh()->is_active)->toBeFalse();
});

it('shows the quota widget and warns at ninety percent', function () {
    $plan = Plan::factory()->create(['student_limit' => 10]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id, 'slug' => 'bimbel-ktn']);
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant);

    foreach (range(1, 9) as $number) {
        courseMember($tenant, RoleName::Siswa);
    }

    expect(app(StudentQuota::class)->usageLabel($tenant))->toBe('Siswa aktif: 9/10. Kuota hampir penuh.');

    Livewire::test(StudentQuotaWidget::class)
        ->assertSee('9/10')
        ->assertSee('Kuota hampir penuh.');

    $this->actingAs($admin)
        ->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('9/10')
        ->assertSee('Kuota hampir penuh.');
});
