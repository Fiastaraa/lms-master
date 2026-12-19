<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Filament\App\Resources\CourseResource\Pages\ManageQuizAttempts;
use App\Filament\App\Resources\CourseResource\Pages\ManageQuizzes;
use App\Filament\App\Resources\CourseResource\Pages\ViewCourse;
use App\Filament\App\Resources\CourseResource\RelationManagers\ModulesRelationManager;
use App\Filament\App\Resources\CourseResource\RelationManagers\QuizzesRelationManager;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizAccess;
use App\Quizzes\QuizBuilder;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function quizBuilderMember(Tenant $tenant, RoleName $role, ?string $suffix = null): User
{
    $token = $suffix ?? (string) str()->ulid();
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create([
        'tenant_id' => $tenant->id,
        'username' => strtolower($role->value).'_'.$token,
        'email' => $role === RoleName::Siswa ? null : strtolower($role->value).'_'.$token.'@ktn.test',
    ]);

    $user->assignTenantRole($role);

    return $user->fresh() ?? $user;
}

function switchQuizActor(User $user, Tenant $tenant): void
{
    test()->flushSession();
    test()->actingAs($user);
    setPermissionsTeamId($tenant->id);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);
    TenantContext::set($tenant);
}

/**
 * @return list<array{body: string, options: list<array{body: string, is_correct: bool}>}>
 */
function sampleQuestionsPayload(int $count = 10): array
{
    $questions = [];

    for ($i = 1; $i <= $count; $i++) {
        $optionCount = match ($i % 3) {
            0 => 5,
            1 => 2,
            default => 4,
        };

        $options = [];
        for ($j = 1; $j <= $optionCount; $j++) {
            $options[] = [
                'body' => "Pilihan {$i}.{$j}",
                'is_correct' => $j === 1,
            ];
        }

        $questions[] = [
            'body' => "Pertanyaan nomor {$i}?",
            'options' => $options,
        ];
    }

    return $questions;
}

it('lets an assigned guru build a 10-question quiz, reorder questions, and delete the quiz', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $guru = actingAsTenantUser(RoleName::Guru, $tenant);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika Lanjut',
        'status' => CourseStatus::Published,
    ]);

    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);

    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Modul Aljabar',
    ]);

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => ViewCourse::class,
    ])->assertTableActionVisible('quizzes', $module);

    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertOk();

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('create')
        ->set('mountedTableActionsData.0', [
            'title' => 'Evaluasi Aljabar 10 Soal',
            'pass_score' => 80,
            'max_attempts' => 2,
            'duration_minutes' => 30,
            'questions' => sampleQuestionsPayload(10),
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    /** @var Quiz $quiz */
    $quiz = Quiz::query()->where('module_id', $module->id)->where('title', 'Evaluasi Aljabar 10 Soal')->firstOrFail();

    expect($quiz->tenant_id)->toBe($tenant->id)
        ->and($quiz->pass_score)->toBe(80)
        ->and($quiz->max_attempts)->toBe(2)
        ->and($quiz->duration_minutes)->toBe(30)
        ->and($quiz->questions()->count())->toBe(10)
        ->and($quiz->questions()->where('tenant_id', $tenant->id)->count())->toBe(10);

    $orderedBodies = $quiz->questions()->pluck('body')->all();
    expect($orderedBodies[0])->toBe('Pertanyaan nomor 1?')
        ->and($orderedBodies[9])->toBe('Pertanyaan nomor 10?');

    $formData = QuizBuilder::toFormData($quiz);
    $reorderedQuestions = array_reverse($formData['questions']);
    $reorderedQuestions[0]['body'] = 'Pertanyaan nomor 10 (revisi)?';

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('edit', $quiz)
        ->set('mountedTableActionsData.0', [
            'title' => 'Evaluasi Aljabar Revisi',
            'pass_score' => 75,
            'max_attempts' => null,
            'duration_minutes' => 45,
            'questions' => $reorderedQuestions,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $quiz->refresh();
    $updatedBodies = $quiz->questions()->pluck('body')->all();

    expect($quiz->title)->toBe('Evaluasi Aljabar Revisi')
        ->and($quiz->pass_score)->toBe(75)
        ->and($quiz->max_attempts)->toBeNull()
        ->and($quiz->duration_minutes)->toBe(45)
        ->and($updatedBodies[0])->toBe('Pertanyaan nomor 10 (revisi)?')
        ->and($updatedBodies[9])->toBe('Pertanyaan nomor 1?');

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->callTableAction('delete', $quiz)
        ->assertHasNoTableActionErrors();

    expect(Quiz::query()->whereKey($quiz->id)->exists())->toBeFalse();
});

it('rejects quiz form submissions violating question or correct-option rules', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $guru = actingAsTenantUser(RoleName::Guru, $tenant);

    $course = Course::factory()->forTenant($tenant)->create();
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);

    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Modul Validasi',
    ]);

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('create')
        ->set('mountedTableActionsData.0', [
            'title' => 'Tanpa Soal',
            'pass_score' => 75,
            'questions' => [],
        ])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['questions']);

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('create')
        ->set('mountedTableActionsData.0', [
            'title' => 'Opsi Kurang',
            'pass_score' => 75,
            'questions' => [
                [
                    'body' => 'Hanya 1 opsi?',
                    'options' => [
                        ['body' => 'Satu', 'is_correct' => true],
                    ],
                ],
            ],
        ])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['questions.0.options']);

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('create')
        ->set('mountedTableActionsData.0', [
            'title' => 'Tanpa Jawaban Benar',
            'pass_score' => 75,
            'questions' => [
                [
                    'body' => 'Mana jawaban benar?',
                    'options' => [
                        ['body' => 'A', 'is_correct' => false],
                        ['body' => 'B', 'is_correct' => false],
                    ],
                ],
            ],
        ])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['questions.0.options']);

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->mountTableAction('create')
        ->set('mountedTableActionsData.0', [
            'title' => 'Dua Jawaban Benar',
            'pass_score' => 75,
            'questions' => [
                [
                    'body' => 'Mana jawaban benar?',
                    'options' => [
                        ['body' => 'A', 'is_correct' => true],
                        ['body' => 'B', 'is_correct' => true],
                        ['body' => 'C', 'is_correct' => false],
                    ],
                ],
            ],
        ])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['questions.0.options']);

    expect(Quiz::query()->where('module_id', $module->id)->exists())->toBeFalse();
});

it('enforces quiz policy and read-only attempts access across roles and tenants', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $tenantB = Tenant::factory()->create(['slug' => 'bimbel-lain']);

    $course = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    $hiddenCourse = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);

    $module = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $course->id, 'title' => 'Bab 1']);
    $hiddenModule = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $hiddenCourse->id, 'title' => 'Bab 2']);

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Bab 1',
        'pass_score' => 75,
        'questions' => sampleQuestionsPayload(2),
    ]);

    $adminA = quizBuilderMember($tenantA, RoleName::AdminTenant, 'adm_a');
    $kurikulumA = quizBuilderMember($tenantA, RoleName::Kurikulum, 'kur_a');
    $guruAssigned = quizBuilderMember($tenantA, RoleName::Guru, 'guru_asg');
    $guruOther = quizBuilderMember($tenantA, RoleName::Guru, 'guru_oth');
    $mentorA = quizBuilderMember($tenantA, RoleName::Mentor, 'mtr_a');
    $mentee = quizBuilderMember($tenantA, RoleName::Siswa, 'mentee');
    $otherStudent = quizBuilderMember($tenantA, RoleName::Siswa, 'other_std');
    $adminB = quizBuilderMember($tenantB, RoleName::AdminTenant, 'adm_b');

    CourseTeacher::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $course->id, 'user_id' => $guruAssigned->id]);
    Enrollment::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $course->id, 'student_id' => $mentee->id, 'status' => EnrollmentStatus::Active]);
    Enrollment::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $course->id, 'student_id' => $otherStudent->id, 'status' => EnrollmentStatus::Active]);
    MentorAssignment::query()->create(['tenant_id' => $tenantA->id, 'mentor_id' => $mentorA->id, 'student_id' => $mentee->id]);

    $menteeAttempt = QuizAttempt::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quiz->id,
        'student_id' => $mentee->id,
        'score' => 90,
        'passed' => true,
        'started_at' => now()->subMinutes(15),
        'submitted_at' => now()->subMinutes(5),
    ]);

    $otherAttempt = QuizAttempt::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quiz->id,
        'student_id' => $otherStudent->id,
        'score' => 50,
        'passed' => false,
        'started_at' => now()->subMinutes(10),
        'submitted_at' => now()->subMinutes(2),
    ]);

    // Policy assertions
    setPermissionsTeamId($tenantA->id);
    expect($adminA->can('create', [Quiz::class, $module]))->toBeTrue()
        ->and($adminA->can('update', $quiz))->toBeTrue()
        ->and($adminA->can('delete', $quiz))->toBeTrue()
        ->and($adminA->can('viewAttempts', $quiz))->toBeTrue()
        ->and($guruAssigned->can('create', [Quiz::class, $module]))->toBeTrue()
        ->and($guruAssigned->can('create', [Quiz::class, $hiddenModule]))->toBeFalse()
        ->and($guruOther->can('create', [Quiz::class, $module]))->toBeFalse()
        ->and($guruOther->can('update', $quiz))->toBeFalse()
        ->and($guruOther->can('viewAttempts', $quiz))->toBeFalse()
        ->and($kurikulumA->can('view', $quiz))->toBeTrue()
        ->and($kurikulumA->can('create', [Quiz::class, $module]))->toBeFalse()
        ->and($kurikulumA->can('update', $quiz))->toBeFalse()
        ->and($kurikulumA->can('delete', $quiz))->toBeFalse()
        ->and($kurikulumA->can('viewAttempts', $quiz))->toBeTrue()
        ->and($mentorA->can('view', $quiz))->toBeTrue()
        ->and($mentorA->can('create', [Quiz::class, $module]))->toBeFalse()
        ->and($mentorA->can('viewAttempts', $quiz))->toBeTrue()
        ->and($mentee->can('create', [Quiz::class, $module]))->toBeFalse();

    setPermissionsTeamId($tenantB->id);
    expect($adminB->can('view', $quiz))->toBeFalse()
        ->and($adminB->can('create', [Quiz::class, $module]))->toBeFalse();

    // Kurikulum UI: read-only quizzes + full attempts
    actingAsTenantUser(RoleName::Kurikulum, $tenantA);
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertOk();
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes/{$quiz->id}/attempts")->assertOk();

    Livewire::test(QuizzesRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageQuizzes::class,
    ])
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $quiz)
        ->assertTableActionHidden('delete', $quiz)
        ->assertTableActionVisible('attempts', $quiz);

    Livewire::test(ManageQuizAttempts::class, [
        'record' => $course->id,
        'module' => $module->id,
        'quiz' => $quiz->id,
    ])
        ->assertCanSeeTableRecords([$menteeAttempt, $otherAttempt]);

    // Assigned Guru UI: sees both attempts
    switchQuizActor($guruAssigned, $tenantA);
    Livewire::test(ManageQuizAttempts::class, [
        'record' => $course->id,
        'module' => $module->id,
        'quiz' => $quiz->id,
    ])
        ->assertCanSeeTableRecords([$menteeAttempt, $otherAttempt]);

    // Unassigned Guru: blocked from course quiz pages
    switchQuizActor($guruOther, $tenantA);
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertNotFound();
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes/{$quiz->id}/attempts")->assertNotFound();

    // Mentor UI: read-only, attempts scoped strictly to assigned mentees
    switchQuizActor($mentorA, $tenantA);
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertOk();
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes/{$quiz->id}/attempts")->assertOk();

    expect(app(QuizAccess::class)->attemptsQuery($mentorA, $quiz)->pluck('id')->all())
        ->toBe([$menteeAttempt->id]);

    Livewire::test(ManageQuizAttempts::class, [
        'record' => $course->id,
        'module' => $module->id,
        'quiz' => $quiz->id,
    ])
        ->assertCanSeeTableRecords([$menteeAttempt])
        ->assertCanNotSeeTableRecords([$otherAttempt]);

    // Siswa cannot access Filament quiz builder or attempts pages
    switchQuizActor($mentee, $tenantA);
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertForbidden();
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes/{$quiz->id}/attempts")->assertForbidden();

    // Cross-tenant admin blocked
    switchQuizActor($adminB, $tenantB);
    $this->get("/bimbel-ktn/admin/courses/{$course->id}/modules/{$module->id}/quizzes")->assertForbidden();
});

it('registers the quiz relation manager so a livewire update can open the builder', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-kuis']);
    actingAsTenantUser(RoleName::AdminTenant, $tenant);
    $course = Course::factory()->forTenant($tenant)->create();
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab Kuis',
    ]);

    $html = $this->get('/bimbel-kuis/admin/courses/'.$course->id.'/modules/'.$module->id.'/quizzes')
        ->assertOk()
        ->getContent();

    $snapshot = null;

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        $data = json_decode($json, true);

        if (str_contains((string) ($data['memo']['name'] ?? ''), 'quizzes-relation-manager')) {
            $snapshot = $json;
        }
    }

    expect($snapshot)->not->toBeNull();

    $this->postJson('/livewire/update', [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [[
                'path' => '',
                'method' => 'mountTableAction',
                'params' => ['create'],
            ]],
        ]],
    ])->assertOk();
});

it('keeps the owning tenant on a quiz built without an active tenant context', function () {
    $tenant = Tenant::factory()->create();
    $module = Module::factory()->forTenant($tenant)->create();

    TenantContext::forget();

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Tanpa Konteks',
        'pass_score' => 70,
        'questions' => sampleQuestionsPayload(1),
    ]);

    expect($quiz->tenant_id)->toBe($tenant->id)
        ->and($quiz->questions)->toHaveCount(1)
        ->and($quiz->questions->every(fn ($question): bool => (int) $question->tenant_id === (int) $tenant->id))->toBeTrue()
        ->and($quiz->questions->flatMap->options->every(fn ($option): bool => (int) $option->tenant_id === (int) $tenant->id))->toBeTrue();
});
