<?php

use App\Auth\PermissionTeam;
use App\Authorization\RoleName;
use App\Dashboards\AdminMetrics;
use App\Enums\CourseStatus;
use App\Enums\MaterialType;
use App\Enums\TenantStatus;
use App\Filament\App\Widgets\TenantOverviewWidget;
use App\Filament\Super\Widgets\ExpiringTenantsWidget;
use App\Filament\Super\Widgets\PlatformOverviewWidget;
use App\Materials\MaterialFile;
use App\Models\Course;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\Plan;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizBuilder;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantLogo;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function adminDashUser(?Tenant $tenant, RoleName $role, string $suffix): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create([
        'tenant_id' => $tenant?->id,
        'name' => ucfirst(strtolower($role->value)).' '.$suffix,
        'username' => $role === RoleName::Siswa ? 'siswa_adm_'.$suffix : null,
        'email' => $role === RoleName::Siswa ? null : strtolower($role->value).'_adm_'.$suffix.'@ktn.test',
    ]);

    $user->assignTenantRole($role);

    return $user->fresh() ?? $user;
}

it('shows exact tenant metrics isolated per tenant with short caching', function () {
    Storage::fake('local');
    Storage::fake('public');

    $plan = Plan::factory()->create([
        'student_limit' => 25,
        'storage_quota_mb' => 100,
    ]);

    $tenantA = Tenant::factory()->create([
        'slug' => 'bimbel-alpha',
        'plan_id' => $plan->id,
    ]);
    $tenantB = Tenant::factory()->create([
        'slug' => 'bimbel-beta',
        'plan_id' => $plan->id,
    ]);

    // Tenant B records that must never leak into Tenant A
    $foreignStudent = adminDashUser($tenantB, RoleName::Siswa, 'b1');
    $foreignCourse = Course::factory()->forTenant($tenantB)->create(['status' => CourseStatus::Published]);
    $foreignMod = Module::query()->create(['tenant_id' => $tenantB->id, 'course_id' => $foreignCourse->id, 'title' => 'MB']);
    $foreignMat = Material::query()->create([
        'tenant_id' => $tenantB->id,
        'module_id' => $foreignMod->id,
        'type' => MaterialType::Text,
        'title' => 'TB',
        'body' => '<p>B</p>',
    ]);
    MaterialCompletion::query()->create([
        'tenant_id' => $tenantB->id,
        'material_id' => $foreignMat->id,
        'student_id' => $foreignStudent->id,
        'completed_at' => now(),
    ]);

    // Tenant A records: 1 AdminTenant + 1 Guru + 1 Mentor + 3 Siswa (2 active in last 7 days, 1 old > 7 days)
    $adminA = actingAsTenantUser(RoleName::AdminTenant, $tenantA);
    adminDashUser($tenantA, RoleName::Guru, 'ga');
    adminDashUser($tenantA, RoleName::Mentor, 'ma');
    $sRecentMat = adminDashUser($tenantA, RoleName::Siswa, 's1');
    $sRecentQuiz = adminDashUser($tenantA, RoleName::Siswa, 's2');
    $sStale = adminDashUser($tenantA, RoleName::Siswa, 's3');

    $pubCourse = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Draft]);

    $mod = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $pubCourse->id, 'title' => 'Bab 1']);

    $pdfBytes = 1024 * 1024;
    $logoBytes = 100 * 1024;
    $coverBytes = 200 * 1024;

    $pdfPath = MaterialFile::directory($tenantA).'/sample.pdf';
    Storage::disk('local')->put($pdfPath, str_repeat('a', $pdfBytes));
    $pdfMat = Material::query()->create([
        'tenant_id' => $tenantA->id,
        'module_id' => $mod->id,
        'type' => MaterialType::Pdf,
        'title' => 'Modul PDF',
        'file_path' => $pdfPath,
        'original_name' => 'sample.pdf',
    ]);

    $quiz = QuizBuilder::create($mod, [
        'title' => 'Kuis 1',
        'pass_score' => 75,
        'questions' => [
            [
                'body' => '1+1?',
                'options' => [
                    ['body' => '2', 'is_correct' => true],
                    ['body' => '3', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    MaterialCompletion::query()->create([
        'tenant_id' => $tenantA->id,
        'material_id' => $pdfMat->id,
        'student_id' => $sRecentMat->id,
        'completed_at' => now()->subDays(2),
    ]);

    MaterialCompletion::query()->create([
        'tenant_id' => $tenantA->id,
        'material_id' => $pdfMat->id,
        'student_id' => $sStale->id,
        'completed_at' => now()->subDays(10),
    ]);

    QuizAttempt::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quiz->id,
        'student_id' => $sRecentQuiz->id,
        'score' => 100,
        'passed' => true,
        'started_at' => now()->subDay(),
        'submitted_at' => now()->subDay(),
    ]);

    $logoPath = TenantLogo::directory($tenantA).'/logo.png';
    Storage::disk('public')->put($logoPath, str_repeat('b', $logoBytes));
    $tenantA->forceFill(['logo_path' => $logoPath])->saveQuietly();

    $coverPath = CourseCover::directory($tenantA).'/cover.png';
    Storage::disk('public')->put($coverPath, str_repeat('c', $coverBytes));
    $pubCourse->forceFill(['cover_path' => $coverPath])->saveQuietly();

    AdminMetrics::forgetTenantCache($tenantA->id);
    AdminMetrics::forgetTenantCache($tenantB->id);

    $summary = app(AdminMetrics::class)->tenantSummary($tenantA);

    expect($summary['roles'][RoleName::Siswa->value])->toBe(3)
        ->and($summary['roles'][RoleName::Guru->value])->toBe(1)
        ->and($summary['roles'][RoleName::Mentor->value])->toBe(1)
        ->and($summary['roles'][RoleName::AdminTenant->value])->toBe(1)
        ->and($summary['users_total'])->toBe(6)
        ->and($summary['courses_total'])->toBe(2)
        ->and($summary['courses_published'])->toBe(1)
        ->and($summary['courses_draft'])->toBe(1)
        ->and($summary['student_quota_used'])->toBe(3)
        ->and($summary['student_quota_limit'])->toBe(25)
        ->and($summary['storage_used_bytes'])->toBe($pdfBytes + $logoBytes + $coverBytes)
        ->and($summary['active_students_7d'])->toBe(2)
        ->and(Cache::has("dashboard:tenant:{$tenantA->id}"))->toBeTrue();

    $summaryB = app(AdminMetrics::class)->tenantSummary($tenantB);

    expect($summaryB['roles'][RoleName::Siswa->value])->toBe(1)
        ->and($summaryB['courses_total'])->toBe(1)
        ->and($summaryB['active_students_7d'])->toBe(1)
        ->and($summaryB['student_quota_used'])->toBe(1)
        ->and(Cache::has("dashboard:tenant:{$tenantB->id}"))->toBeTrue();

    adminDashUser($tenantA, RoleName::Siswa, 's4');

    $cached = app(AdminMetrics::class)->tenantSummary($tenantA);

    expect($cached['roles'][RoleName::Siswa->value])->toBe(3)
        ->and($cached['users_total'])->toBe(6);

    AdminMetrics::forgetTenantCache($tenantA->id);

    $fresh = app(AdminMetrics::class)->tenantSummary($tenantA);

    expect($fresh['roles'][RoleName::Siswa->value])->toBe(4)
        ->and($fresh['users_total'])->toBe(7)
        ->and(app(AdminMetrics::class)->tenantSummary($tenantB)['roles'][RoleName::Siswa->value])->toBe(1);

    $this->get('/bimbel-alpha/admin')
        ->assertOk()
        ->assertSee('4/25')
        ->assertSee('Siswa 4 · Guru 1 · Mentor 1 · Kurikulum 0 · Admin 1')
        ->assertSee('1.3 / 100 MB')
        ->assertSee('Siswa aktif 7 hari');

    Livewire::test(TenantOverviewWidget::class)
        ->assertSee('1 terbit · 1 draf')
        ->assertSee('1.3 / 100 MB');

    // Guru cannot see TenantOverviewWidget
    $guru = adminDashUser($tenantA, RoleName::Guru, 'gchk');
    $this->actingAs($guru);
    setPermissionsTeamId($tenantA->id);
    $guru->unsetRelation('roles');
    expect(TenantOverviewWidget::canView())->toBeFalse();
});

it('shows platform counts and expiring or grace tenants on the super admin dashboard', function () {
    $plan = Plan::factory()->create(['name' => 'Paket Pro']);

    $dueSoon = Tenant::factory()->create([
        'name' => 'Bimbel Segera Habis',
        'slug' => 'bimbel-habis',
        'status' => TenantStatus::Active,
        'plan_id' => $plan->id,
        'is_freepass' => false,
        'subscription_ends_at' => today()->addDays(3),
        'grace_ends_at' => null,
    ]);

    $inGrace = Tenant::factory()->create([
        'name' => 'Bimbel Masa Tenggang',
        'slug' => 'bimbel-tenggang',
        'status' => TenantStatus::Active,
        'plan_id' => $plan->id,
        'is_freepass' => false,
        'subscription_ends_at' => today()->subDays(2),
        'grace_ends_at' => today()->addDays(5),
    ]);

    $healthy = Tenant::factory()->create([
        'name' => 'Bimbel Aman',
        'slug' => 'bimbel-aman',
        'status' => TenantStatus::Active,
        'plan_id' => $plan->id,
        'is_freepass' => false,
        'subscription_ends_at' => today()->addDays(30),
        'grace_ends_at' => null,
    ]);

    $freepass = Tenant::factory()->create([
        'name' => 'Bimbel FreePass',
        'slug' => 'bimbel-free',
        'status' => TenantStatus::Active,
        'plan_id' => $plan->id,
        'is_freepass' => true,
        'subscription_ends_at' => today()->subDays(40),
        'grace_ends_at' => today()->subDays(10),
    ]);

    $inactive = Tenant::factory()->create([
        'name' => 'Bimbel Nonaktif',
        'slug' => 'bimbel-off',
        'status' => TenantStatus::Inactive,
        'plan_id' => $plan->id,
        'is_freepass' => false,
        'subscription_ends_at' => today()->subDays(10),
        'grace_ends_at' => today()->subDay(),
    ]);

    adminDashUser($dueSoon, RoleName::Siswa, 'sa1');
    adminDashUser($inGrace, RoleName::Siswa, 'sa2');
    adminDashUser($healthy, RoleName::Siswa, 'sa3');

    $superAdmin = adminDashUser(null, RoleName::SuperAdmin, 'root');
    $this->flushSession();
    $this->actingAs($superAdmin);
    setPermissionsTeamId(PermissionTeam::idFor($superAdmin));

    AdminMetrics::forgetPlatformCache();

    $summary = app(AdminMetrics::class)->platformSummary();

    expect($summary['active_tenants'])->toBe(4)
        ->and($summary['total_tenants'])->toBe(5)
        ->and($summary['total_students'])->toBe(3)
        ->and($summary['attention_tenants_count'])->toBe(2)
        ->and(Cache::has('dashboard:platform'))->toBeTrue();

    expect(PlatformOverviewWidget::canView())->toBeTrue()
        ->and(ExpiringTenantsWidget::canView())->toBeTrue();

    $this->get('/super')
        ->assertOk()
        ->assertSee('Tenant aktif')
        ->assertSee('Total siswa')
        ->assertSee('Jatuh tempo / tenggang')
        ->assertSee('Bimbel Segera Habis')
        ->assertSee('Bimbel Masa Tenggang');

    Livewire::test(ExpiringTenantsWidget::class)
        ->assertCanSeeTableRecords([$dueSoon, $inGrace])
        ->assertCanNotSeeTableRecords([$healthy, $freepass, $inactive]);
});
