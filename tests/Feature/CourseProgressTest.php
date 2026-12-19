<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Learning\CourseProgress;
use App\Livewire\Student\CoursePlayer;
use App\Livewire\Student\MyCourses;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizBuilder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function progressMember(Tenant $tenant, RoleName $role, string $suffix): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create([
        'tenant_id' => $tenant->id,
        'username' => $role === RoleName::Siswa ? 'siswa_prog_'.$suffix : null,
        'email' => $role === RoleName::Siswa ? null : strtolower($role->value).'_prog_'.$suffix.'@ktn.test',
    ]);

    $user->assignTenantRole($role);

    return $user->fresh() ?? $user;
}

it('marks materials completed idempotently and updates progress bars in course player and my courses', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, ['username' => 'siswa_prog_a']);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'IPA Terpadu',
        'status' => CourseStatus::Published,
    ]);

    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab Energi',
    ]);

    $firstMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Energi Kinetik',
        'body' => '<p>Rumus energi kinetik.</p>',
    ]);

    $secondMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Energi Potensial',
        'body' => '<p>Rumus energi potensial.</p>',
    ]);

    Livewire::test(MyCourses::class, ['tenantId' => $tenant->id])
        ->assertSee('0%');

    Livewire::test(CoursePlayer::class, ['tenantId' => $tenant->id, 'courseId' => $course->id])
        ->assertSee('Progres belajar (0/2 selesai)')
        ->assertSee('0%')
        ->assertSee('Tandai selesai')
        ->call('markCompleted')
        ->call('markCompleted')
        ->assertSee('Sudah selesai')
        ->assertSee('Progres belajar (1/2 selesai)')
        ->assertSee('50%');

    expect(MaterialCompletion::query()
        ->where('material_id', $firstMaterial->id)
        ->where('student_id', $student->id)
        ->count())->toBe(1);

    Livewire::test(MyCourses::class, ['tenantId' => $tenant->id])
        ->assertSee('50%');

    // Adding a third material recalculates the percentage automatically (1/3 = 33%)
    $thirdMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Hukum Kekekalan Energi',
        'body' => '<p>Energi tidak dapat diciptakan.</p>',
    ]);

    $summary = app(CourseProgress::class)->summary($student, $course);
    expect($summary['total_items'])->toBe(3)
        ->and($summary['completed_items'])->toBe(1)
        ->and($summary['percentage'])->toBe(33);

    Livewire::test(MyCourses::class, ['tenantId' => $tenant->id])
        ->assertSee('33%');

    // Deleting a material removes it from totals and updates percentage (1/2 = 50%)
    $secondMaterial->delete();
    $afterDelete = app(CourseProgress::class)->summary($student, $course);
    expect($afterDelete['total_items'])->toBe(2)
        ->and($afterDelete['completed_items'])->toBe(1)
        ->and($afterDelete['percentage'])->toBe(50);

    // Deleting completed material cleans up its completion rows
    $firstMaterial->delete();
    expect(MaterialCompletion::query()->where('material_id', $firstMaterial->id)->exists())->toBeFalse()
        ->and(app(CourseProgress::class)->summary($student, $course)['percentage'])->toBe(0);

    expect($thirdMaterial->exists)->toBeTrue();
});

it('includes passed quizzes in total progress and ignores failed attempts', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, ['username' => 'siswa_prog_q']);

    $course = Course::factory()->forTenant($tenant)->create(['status' => CourseStatus::Published]);

    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab Listrik',
    ]);

    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Arus Listrik',
        'body' => '<p>Materi dasar.</p>',
    ]);

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Listrik',
        'pass_score' => 75,
        'questions' => [
            [
                'body' => 'Satuan kuat arus?',
                'options' => [
                    ['body' => 'Ampere', 'is_correct' => true],
                    ['body' => 'Volt', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $progress = app(CourseProgress::class);
    $progress->markMaterialCompleted($student, $material);

    // Failed attempt does not count towards quiz completion (1/2 = 50%)
    QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $student->id,
        'score' => 0,
        'passed' => false,
        'submitted_at' => now(),
    ]);

    expect($progress->summary($student, $course)['percentage'])->toBe(50);

    // Passing attempt completes the quiz item (2/2 = 100%)
    QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $student->id,
        'score' => 100,
        'passed' => true,
        'submitted_at' => now(),
    ]);

    // A second passing attempt on the same quiz must not exceed 100%
    QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $student->id,
        'score' => 100,
        'passed' => true,
        'submitted_at' => now(),
    ]);

    $final = $progress->summary($student, $course);
    expect($final['total_items'])->toBe(2)
        ->and($final['completed_items'])->toBe(2)
        ->and($final['percentage'])->toBe(100);
});

it('averages progress only across the visible course list and ignores stray percentage keys', function () {
    $courseA = Course::factory()->make(['id' => 1]);
    $courseB = Course::factory()->make(['id' => 2]);
    $courses = collect([$courseA, $courseB]);

    $progress = app(CourseProgress::class);

    $average = $progress->averageForVisibleCourses($courses, [
        1 => 40,
        2 => 60,
        99 => 100,
    ]);

    expect($average)->toBe(50);
});

it('isolates material completions by tenant and enrollment and supports clean migration rollback', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'bimbel-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'bimbel-b']);

    $course = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    $module = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $course->id, 'title' => 'Bab 1']);
    $material = Material::query()->create([
        'tenant_id' => $tenantA->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Teks 1',
        'body' => '<p>Isi</p>',
    ]);

    $unenrolled = progressMember($tenantA, RoleName::Siswa, 'un');
    $guru = progressMember($tenantA, RoleName::Guru, 'gr');
    $foreignStudent = progressMember($tenantB, RoleName::Siswa, 'fr');

    $progress = app(CourseProgress::class);

    expect(fn () => $progress->markMaterialCompleted($unenrolled, $material))
        ->toThrow(AuthorizationException::class);

    expect(fn () => $progress->markMaterialCompleted($guru, $material))
        ->toThrow(AuthorizationException::class);

    expect(fn () => MaterialCompletion::query()->create([
        'tenant_id' => $tenantA->id,
        'material_id' => $material->id,
        'student_id' => $foreignStudent->id,
    ]))->toThrow(ValidationException::class);

    $this->artisan('migrate:rollback', [
        '--path' => 'database/migrations/2026_12_14_120000_create_material_completions_table.php',
        '--force' => true,
    ])->assertSuccessful();
    expect(Schema::hasTable('material_completions'))->toBeFalse();

    $this->artisan('migrate')->assertSuccessful();
    expect(Schema::hasTable('material_completions'))->toBeTrue();
});
