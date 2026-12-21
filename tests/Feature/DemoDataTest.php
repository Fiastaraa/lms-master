<?php

use App\Authorization\RoleName;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\UiPreviewSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('seeds a freepass bimbel ktn demo with a course, twenty students, and no invoice', function () {
    $this->seed();
    $this->seed(UiPreviewSeeder::class);

    $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->firstOrFail();
    $studentIds = User::query()
        ->where('tenant_id', $tenant->id)
        ->whereNotNull('username')
        ->pluck('id');

    $student = User::query()->where('username', 'demo.siswa')->firstOrFail();
    $attempt = QuizAttempt::query()->where('student_id', $student->id)->whereNotNull('submitted_at')->firstOrFail();

    expect($attempt->score)->toBe(100)
        ->and($attempt->answers()->where('is_correct', true)->count())->toBe(1);

    expect($tenant->is_freepass)->toBeTrue()
        ->and($tenant->subscription_ends_at)->toBeNull()
        ->and($tenant->grace_ends_at)->toBeNull()
        ->and($studentIds)->toHaveCount(20)
        ->and(Enrollment::query()->where('tenant_id', $tenant->id)->where('status', 'active')->count())->toBe(20)
        ->and(QuizAttempt::query()->where('tenant_id', $tenant->id)->whereNotNull('submitted_at')->count())->toBeGreaterThan(0)
        ->and(Invoice::query()->where('tenant_id', $tenant->id)->count())->toBe(0);

    $student = User::query()->where('username', 'demo.siswa')->firstOrFail();
    $this->actingAs($student);
    setPermissionsTeamId($tenant->id);

    $started = microtime(true);
    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Matematika Dasar');
    expect(microtime(true) - $started)->toBeLessThan(2.0);
});

it('keeps the student home under two seconds when five hundred students exist', function () {
    $this->seed();
    $this->seed(UiPreviewSeeder::class);

    $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->firstOrFail();
    $password = Hash::make('password');
    $now = now();
    $rows = [];

    for ($i = 1; $i <= 480; $i++) {
        $rows[] = [
            'tenant_id' => $tenant->id,
            'name' => 'Siswa beban '.$i,
            'username' => sprintf('beban_%03d', $i),
            'email' => null,
            'password' => $password,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    User::query()->insert($rows);

    $roleId = DB::table('roles')->where('name', RoleName::Siswa->value)->value('id');
    $newIds = User::query()->where('username', 'like', 'beban_%')->pluck('id');
    $pivots = [];

    foreach ($newIds as $id) {
        $pivots[] = [
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => $id,
            'tenant_id' => $tenant->id,
        ];
    }

    DB::table('model_has_roles')->insert($pivots);

    expect(User::query()->where('tenant_id', $tenant->id)->whereNotNull('username')->count())->toBe(500);

    $student = User::query()->where('username', 'demo.siswa')->firstOrFail();
    $this->actingAs($student);
    setPermissionsTeamId($tenant->id);

    $started = microtime(true);
    $this->get(route('tenant.home', $tenant))->assertOk()->assertSee('Matematika Dasar');
    expect(microtime(true) - $started)->toBeLessThan(2.0);
});
