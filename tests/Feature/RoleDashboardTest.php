<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Filament\App\Widgets\MentorMenteeProgressWidget;
use App\Filament\App\Widgets\TeacherStudentProgressWidget;
use App\Learning\CourseProgress;
use App\Livewire\Student\MyCourses;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizBuilder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function roleDashMember(Tenant $tenant, RoleName $role, string $suffix): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create([
        'tenant_id' => $tenant->id,
        'name' => ucfirst(strtolower($role->value)).' '.$suffix,
        'username' => $role === RoleName::Siswa ? 'siswa_dash_'.$suffix : null,
        'email' => $role === RoleName::Siswa ? null : strtolower($role->value).'_dash_'.$suffix.'@ktn.test',
    ]);

    $user->assignTenantRole($role);

    return $user->fresh() ?? $user;
}

it('shows running courses, average progress, and latest quiz score on the student dashboard', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, [
        'name' => 'Siswa Hebat',
        'username' => 'siswa_dash_main',
    ]);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika Dashboard',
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
        'title' => 'Bab 1',
    ]);

    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Materi 1',
        'body' => '<p>Isi</p>',
    ]);

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Evaluasi',
        'pass_score' => 70,
        'questions' => [
            [
                'body' => '2 + 2?',
                'options' => [
                    ['body' => '4', 'is_correct' => true],
                    ['body' => '5', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    Livewire::test(MyCourses::class, ['tenantId' => $tenant->id])
        ->assertSee('Kursus berjalan')
        ->assertSee('Rata-rata progres')
        ->assertSee('Nilai kuis terakhir')
        ->assertSee('Belum ada');

    app(CourseProgress::class)->markMaterialCompleted($student, $material);

    QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $student->id,
        'score' => 100,
        'passed' => true,
        'submitted_at' => now(),
    ]);

    expect(CourseProgress::percentage(2, 2))->toBe(100)
        ->and(app(CourseProgress::class)->summary($student, $course->fresh())['percentage'])->toBe(100);

    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('100%')
        ->assertSee('Kuis Evaluasi')
        ->assertSee('Lulus')
        ->assertSee('Kuis terakhir: 100%');
});

it('scopes teacher and mentor dashboard widgets strictly to assigned courses, mentees, and tenant', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $otherTenant = Tenant::factory()->create(['slug' => 'bimbel-lain']);

    $foreignStudent = roleDashMember($otherTenant, RoleName::Siswa, 'fx');
    $foreignCourse = Course::factory()->forTenant($otherTenant)->create([
        'title' => 'Biologi Tenant Lain',
        'status' => CourseStatus::Published,
    ]);
    Enrollment::query()->create([
        'tenant_id' => $otherTenant->id,
        'course_id' => $foreignCourse->id,
        'student_id' => $foreignStudent->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $guru = actingAsTenantUser(RoleName::Guru, $tenant, ['name' => 'Guru A']);
    $mentor = roleDashMember($tenant, RoleName::Mentor, 'm1');
    $studentAssignedMentee = roleDashMember($tenant, RoleName::Siswa, 's1');
    $studentAssignedOther = roleDashMember($tenant, RoleName::Siswa, 's2');
    $studentUnassignedCourse = roleDashMember($tenant, RoleName::Siswa, 's3');

    $assignedCourse = Course::factory()->forTenant($tenant)->create([
        'title' => 'Fisika Kelas 8',
        'status' => CourseStatus::Published,
    ]);
    $unassignedCourse = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kimia Kelas 8',
        'status' => CourseStatus::Published,
    ]);

    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assignedCourse->id,
        'user_id' => $guru->id,
    ]);

    MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $mentor->id,
        'student_id' => $studentAssignedMentee->id,
    ]);

    $enrollMentee = Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assignedCourse->id,
        'student_id' => $studentAssignedMentee->id,
        'status' => EnrollmentStatus::Active,
    ]);
    $enrollPeer = Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assignedCourse->id,
        'student_id' => $studentAssignedOther->id,
        'status' => EnrollmentStatus::Active,
    ]);
    $enrollHiddenCourse = Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $unassignedCourse->id,
        'student_id' => $studentUnassignedCourse->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assignedCourse->id,
        'title' => 'Bab Gerak',
    ]);
    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'GLB',
        'body' => '<p>Gerak lurus</p>',
    ]);
    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis GLB',
        'pass_score' => 75,
        'questions' => [
            [
                'body' => 'Satuan kecepatan?',
                'options' => [
                    ['body' => 'm/s', 'is_correct' => true],
                    ['body' => 'kg', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    app(CourseProgress::class)->markMaterialCompleted($studentAssignedMentee, $material);
    QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $studentAssignedMentee->id,
        'score' => 100,
        'passed' => true,
        'submitted_at' => now(),
    ]);

    // Guru: sees assigned course students only (s1 with 100% (2/2), s2 with 0% (0/2)); does not see s3 or foreign
    expect(TeacherStudentProgressWidget::canView())->toBeTrue()
        ->and(MentorMenteeProgressWidget::canView())->toBeFalse();

    $this->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('Progres Siswa per Kursus')
        ->assertDontSee('Progres & Nilai Siswa Binaan');

    Livewire::test(TeacherStudentProgressWidget::class)
        ->assertCanSeeTableRecords([$enrollMentee, $enrollPeer])
        ->assertCanNotSeeTableRecords([$enrollHiddenCourse])
        ->assertSee('100% (2/2)')
        ->assertSee('100% (Lulus)')
        ->assertSee('0% (0/2)');

    // Mentor: sees mentee s1 only; does not see non-mentees s2/s3 or foreign
    $this->flushSession();
    $this->actingAs($mentor);
    setPermissionsTeamId($tenant->id);
    $mentor->unsetRelation('roles');
    $mentor->unsetRelation('permissions');

    expect(MentorMenteeProgressWidget::canView())->toBeTrue()
        ->and(TeacherStudentProgressWidget::canView())->toBeFalse();

    $this->get('/bimbel-ktn/admin')
        ->assertOk()
        ->assertSee('Progres & Nilai Siswa Binaan')
        ->assertDontSee('Progres Siswa per Kursus');

    Livewire::test(MentorMenteeProgressWidget::class)
        ->assertCanSeeTableRecords([$enrollMentee])
        ->assertCanNotSeeTableRecords([$enrollPeer, $enrollHiddenCourse])
        ->assertSee('100% (2/2)')
        ->assertSee('100% (Lulus) — Kuis GLB');
});
