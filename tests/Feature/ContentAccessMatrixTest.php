<?php

use App\Authorization\RoleName;
use App\Courses\CourseEnrollment;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Materials\MaterialFile;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizBuilder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Sumber kebenaran tunggal: peran x aksi x resource x situasi.
 * Sel yang tidak disebut ditolak.
 *
 * @return array<string, array<string, list<string>>>
 */
function contentAccessMatrix(): array
{
    $courseReaders = ['admin', 'kurikulum', 'guru_assigned', 'mentor', 'siswa_enrolled'];
    $draftReaders = ['admin', 'kurikulum', 'guru_assigned', 'mentor'];
    $tenantReaders = ['admin', 'kurikulum'];
    $courseWriters = ['admin', 'kurikulum'];
    $materialWriters = ['admin', 'guru_assigned'];
    $quizWriters = ['admin', 'guru_assigned'];
    $staffEnrollmentReaders = ['admin', 'kurikulum', 'guru_assigned', 'guru_unassigned'];

    return [
        'course.view' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'course.update' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'course.delete' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'module.view' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'module.create' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'module.update' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'module.delete' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'module.reorder' => [
            'published' => $courseWriters,
            'draft' => $courseWriters,
            'unrelated' => $courseWriters,
            'foreign' => ['other_admin'],
        ],
        'material.view' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'material.create' => [
            'published' => $materialWriters,
            'draft' => $materialWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'material.update' => [
            'published' => $materialWriters,
            'draft' => $materialWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'material.delete' => [
            'published' => $materialWriters,
            'draft' => $materialWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'quiz.view' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'quiz.create' => [
            'published' => $quizWriters,
            'draft' => $quizWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'quiz.update' => [
            'published' => $quizWriters,
            'draft' => $quizWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'quiz.delete' => [
            'published' => $quizWriters,
            'draft' => $quizWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'quiz.viewAttempts' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'material.reorder' => [
            'published' => $materialWriters,
            'draft' => $materialWriters,
            'unrelated' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'pdf.stream' => [
            'published' => $courseReaders,
            'draft' => $draftReaders,
            'unrelated' => $tenantReaders,
            'foreign' => ['other_admin'],
        ],
        'enrollment.view' => [
            'active' => [...$staffEnrollmentReaders, 'siswa_enrolled'],
            'mentee' => [...$staffEnrollmentReaders, 'mentor'],
            'withdrawn' => [...$staffEnrollmentReaders, 'siswa_withdrawn'],
            'foreign' => ['other_admin'],
        ],
        'enrollment.update' => [
            'active' => ['admin'],
            'mentee' => ['admin'],
            'withdrawn' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'enrollment.delete' => [
            'active' => ['admin'],
            'mentee' => ['admin'],
            'withdrawn' => ['admin'],
            'foreign' => ['other_admin'],
        ],
        'course.create' => [
            'own' => ['admin', 'kurikulum', 'other_admin'],
        ],
        'enrollment.create' => [
            'own' => ['admin', 'other_admin'],
        ],
    ];
}

it('follows the content access matrix for every role, including unenrolled and withdrawn students', function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    Storage::fake('local');

    $tenant = Tenant::factory()->create(['slug' => 'bimbel-akses']);
    $other = Tenant::factory()->create(['slug' => 'bimbel-lain']);

    $actors = [
        'admin' => courseMember($tenant, RoleName::AdminTenant),
        'kurikulum' => courseMember($tenant, RoleName::Kurikulum),
        'guru_assigned' => courseMember($tenant, RoleName::Guru),
        'guru_unassigned' => courseMember($tenant, RoleName::Guru),
        'mentor' => courseMember($tenant, RoleName::Mentor),
        'mentor_empty' => courseMember($tenant, RoleName::Mentor),
        'siswa_enrolled' => courseMember($tenant, RoleName::Siswa),
        'siswa_unenrolled' => courseMember($tenant, RoleName::Siswa),
        'siswa_withdrawn' => courseMember($tenant, RoleName::Siswa),
        'super_admin' => User::factory()->superAdmin()->create(),
        'other_admin' => courseMember($other, RoleName::AdminTenant),
    ];
    $binaan = courseMember($tenant, RoleName::Siswa);

    MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $actors['mentor']->id,
        'student_id' => $binaan->id,
    ]);

    $published = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Terbit']);
    $draft = Course::factory()->forTenant($tenant)->create([
        'title' => 'Draf',
        'status' => CourseStatus::Draft,
    ]);
    $unrelated = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Tanpa peserta']);
    $foreignCourse = Course::factory()->forTenant($other)->published()->create(['title' => 'Asing']);

    foreach ([$published, $draft] as $course) {
        CourseTeacher::query()->create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'user_id' => $actors['guru_assigned']->id,
        ]);
    }

    foreach ([$published, $draft] as $course) {
        foreach ([$actors['siswa_enrolled'], $binaan] as $student) {
            Enrollment::query()->create([
                'tenant_id' => $tenant->id,
                'course_id' => $course->id,
                'student_id' => $student->id,
                'status' => EnrollmentStatus::Active,
                'enrolled_at' => now(),
            ]);
        }
    }

    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $published->id,
        'student_id' => $actors['siswa_withdrawn']->id,
        'status' => EnrollmentStatus::Withdrawn,
        'enrolled_at' => now(),
    ]);

    $courses = [
        'published' => $published,
        'draft' => $draft,
        'unrelated' => $unrelated,
        'foreign' => $foreignCourse,
    ];
    $modules = [];
    $pdfs = [];
    $quizzes = [];

    foreach ($courses as $key => $course) {
        $owner = $key === 'foreign' ? $other : $tenant;
        $modules[$key] = Module::query()->create([
            'tenant_id' => $owner->id,
            'course_id' => $course->id,
            'title' => 'Modul '.$key,
        ]);
        $path = MaterialFile::directory($owner).'/'.$key.'.pdf';
        Storage::disk('local')->put($path, 'pdf-'.$key);
        $pdf = new Material([
            'tenant_id' => $owner->id,
            'module_id' => $modules[$key]->id,
            'type' => MaterialType::Pdf,
            'title' => 'PDF '.$key,
            'file_path' => $path,
            'original_name' => $key.'.pdf',
            'file_size' => 8,
            'position' => 1,
        ]);
        $pdf->saveQuietly();
        $pdfs[$key] = $pdf;
        $quizzes[$key] = QuizBuilder::create($modules[$key], [
            'title' => 'Kuis '.$key,
            'pass_score' => 75,
            'questions' => [[
                'body' => 'Soal '.$key.'?',
                'options' => [
                    ['body' => 'Benar', 'is_correct' => true],
                    ['body' => 'Salah', 'is_correct' => false],
                ],
            ]],
        ]);
    }

    $enrollments = [
        'active' => Enrollment::query()->where('student_id', $actors['siswa_enrolled']->id)->where('course_id', $published->id)->first(),
        'mentee' => Enrollment::query()->where('student_id', $binaan->id)->where('course_id', $published->id)->first(),
        'withdrawn' => Enrollment::query()->where('student_id', $actors['siswa_withdrawn']->id)->first(),
        'foreign' => Enrollment::factory()->forTenant($other)->create(),
    ];

    $failures = [];
    $checked = 0;

    foreach (contentAccessMatrix() as $key => $situations) {
        [$resource, $action] = explode('.', $key);

        foreach ($situations as $situation => $allowedActors) {
            foreach (array_keys($actors) as $actorKey) {
                $expected = in_array($actorKey, $allowedActors, true);
                $actual = contentAbility($actors[$actorKey], $action, $resource, $situation, $courses, $modules, $pdfs, $enrollments, $quizzes);

                $checked++;

                if ($actual !== $expected) {
                    $failures[] = $actorKey.' '.$key.' '.$situation.': diharapkan '.($expected ? 'boleh' : 'ditolak');
                }
            }
        }
    }

    expect($failures)->toBe([])
        ->and($checked)->toBe(990);

    foreach (['published', 'draft', 'unrelated', 'foreign'] as $situation) {
        $material = $pdfs[$situation];
        $url = route('tenant.materials.show', [
            'tenant' => $situation === 'foreign' ? $other : $tenant,
            'material' => $material->id,
        ]);

        foreach ($actors as $actorKey => $actor) {
            $expected = in_array($actorKey, contentAccessMatrix()['pdf.stream'][$situation], true);
            $status = $this->actingAs($actor)->get($url)->getStatusCode();
            $ok = $status === 200;

            if ($ok !== $expected) {
                $failures[] = $actorKey.' pdf.route '.$situation.': status '.$status;
            }
        }
    }

    expect($failures)->toBe([])
        ->and($this->get('/storage/'.$pdfs['published']->file_path)->getStatusCode())->toBe(403);

    $admin = $actors['admin'];
    $created = app(CourseEnrollment::class)->enroll($admin, $unrelated, $actors['siswa_unenrolled']);

    expect($created->isActive())->toBeTrue();

    app(CourseEnrollment::class)->withdraw($admin, $created->fresh());

    expect($created->fresh()->status)->toBe(EnrollmentStatus::Withdrawn);

    expect(fn () => app(CourseEnrollment::class)->enroll($actors['kurikulum'], $unrelated, $actors['siswa_unenrolled']))->toThrow(ValidationException::class);
    expect(fn () => app(CourseEnrollment::class)->enroll($actors['guru_assigned'], $unrelated, $actors['siswa_unenrolled']))->toThrow(ValidationException::class);
    expect(fn () => app(CourseEnrollment::class)->enroll($actors['other_admin'], $published, $actors['siswa_unenrolled']))->toThrow(ValidationException::class);
    expect(fn () => app(CourseEnrollment::class)->withdraw($actors['kurikulum'], $enrollments['active']))->toThrow(ValidationException::class);
    expect(fn () => app(CourseEnrollment::class)->withdraw($actors['guru_assigned'], $enrollments['active']))->toThrow(ValidationException::class);
});

/**
 * @param  array<string, Course>  $courses
 * @param  array<string, Module>  $modules
 * @param  array<string, Material>  $pdfs
 * @param  array<string, Enrollment>  $enrollments
 * @param  array<string, Quiz>  $quizzes
 */
function contentAbility(User $actor, string $action, string $resource, string $situation, array $courses, array $modules, array $pdfs, array $enrollments, array $quizzes): bool
{
    $arguments = match ($resource) {
        'course' => $action === 'create' ? [Course::class] : [$courses[$situation]],
        'module' => match ($action) {
            'create', 'reorder' => [Module::class, $courses[$situation]],
            default => [$modules[$situation]],
        },
        'material' => match ($action) {
            'create', 'reorder' => [Material::class, $modules[$situation]],
            default => [$pdfs[$situation]],
        },
        'quiz' => match ($action) {
            'create' => [Quiz::class, $modules[$situation]],
            default => [$quizzes[$situation]],
        },
        'enrollment' => $action === 'create' ? [Enrollment::class] : [$enrollments[$situation]],
        'pdf' => [$pdfs[$situation]],
        default => throw new InvalidArgumentException($resource),
    };

    return Gate::forUser($actor)->allows($action === 'stream' ? 'stream' : $action, count($arguments) === 1 ? $arguments[0] : $arguments);
}

it('keeps content models in the tenant isolation dataset', function () {
    expect(array_values(tenantOwnedModels()))->toContain(
        Course::class,
        Module::class,
        Material::class,
        Enrollment::class,
        Quiz::class,
        Question::class,
        Option::class,
        QuizAttempt::class,
        AttemptAnswer::class,
    );
});

it('denies content policies across tenants', function (string $model) {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $recordA = makeTenantRecord($model, $tenantA);
    $recordB = makeTenantRecord($model, $tenantB);
    $adminA = courseMember($tenantA, RoleName::AdminTenant);
    $adminB = courseMember($tenantB, RoleName::AdminTenant);

    expect($adminA->can('view', $recordB))->toBeFalse()
        ->and($adminA->can('update', $recordB))->toBeFalse()
        ->and($adminA->can('delete', $recordB))->toBeFalse()
        ->and($adminB->can('view', $recordA))->toBeFalse()
        ->and($adminB->can('update', $recordA))->toBeFalse()
        ->and($adminB->can('delete', $recordA))->toBeFalse();
})->with([
    'course' => Course::class,
    'module' => Module::class,
    'material' => Material::class,
    'enrollment' => Enrollment::class,
    'quiz' => Quiz::class,
]);
