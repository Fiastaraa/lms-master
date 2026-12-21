<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Learning\CourseProgress;
use App\Livewire\Student\QuizTaker;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Option;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Quizzes\GradeQuiz;
use App\Quizzes\QuizBuilder;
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

it('lets an enrolled student take a quiz, stores draft answers, grades on server, and updates progress', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, ['username' => 'siswa_qt_1']);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika Dasar',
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
        'title' => 'Bab Pecahan',
    ]);

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Pecahan',
        'pass_score' => 75,
        'max_attempts' => 2,
        'duration_minutes' => 15,
        'questions' => [
            [
                'body' => 'Berapa 2 + 3?',
                'options' => [
                    ['body' => 'Lima', 'is_correct' => true],
                    ['body' => 'Empat', 'is_correct' => false],
                ],
            ],
            [
                'body' => 'Berapa 5 - 2?',
                'options' => [
                    ['body' => 'Tiga', 'is_correct' => true],
                    ['body' => 'Satu', 'is_correct' => false],
                ],
            ],
            [
                'body' => 'Berapa 4 x 2?',
                'options' => [
                    ['body' => 'Delapan', 'is_correct' => true],
                    ['body' => 'Enam', 'is_correct' => false],
                ],
            ],
            [
                'body' => 'Berapa 9 / 3?',
                'options' => [
                    ['body' => 'Tiga', 'is_correct' => true],
                    ['body' => 'Dua', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $questions = $quiz->questions()->with('options')->get()->values();

    $this->get("/bimbel-ktn/courses/{$course->slug}/quizzes/{$quiz->id}")
        ->assertOk()
        ->assertSee('Kuis Pecahan')
        ->assertSee('Mulai Kuis');

    $component = Livewire::test(QuizTaker::class, [
        'tenantId' => $tenant->id,
        'courseId' => $course->id,
        'quizId' => $quiz->id,
    ])
        ->call('startAttempt')
        ->assertSee('Berapa 2 + 3?')
        ->assertSee('Lima');

    // Inspect serialized Livewire state & rendered HTML: answer key must never leak to client
    $snapshotJson = json_encode($component->snapshot);
    $html = $component->html();
    expect($snapshotJson)->not->toContain('is_correct')
        ->and($snapshotJson)->not->toContain('correct_option_id')
        ->and($html)->not->toContain('is_correct')
        ->and($html)->not->toContain('Jawaban Benar');

    // Answer 3 of 4 correctly (75% = pass_score) and navigate across questions
    $q0Correct = $questions[0]->options->firstWhere('is_correct', true);
    $q1Correct = $questions[1]->options->firstWhere('is_correct', true);
    $q2Wrong = $questions[2]->options->firstWhere('is_correct', false);
    $q3Correct = $questions[3]->options->firstWhere('is_correct', true);

    $component
        ->call('selectOption', $questions[0]->id, $q0Correct->id)
        ->call('nextQuestion')
        ->assertSee('Berapa 5 - 2?')
        ->call('selectOption', $questions[1]->id, $q1Correct->id)
        ->call('goToQuestion', 2)
        ->call('selectOption', $questions[2]->id, $q2Wrong->id)
        ->call('nextQuestion')
        ->call('selectOption', $questions[3]->id, $q3Correct->id);

    expect(AttemptAnswer::query()->count())->toBe(4);

    // Double submit stays idempotent and keeps 1 attempt
    $component
        ->call('submitQuiz')
        ->call('submitQuiz')
        ->assertSee('Skor Kamu: 75%')
        ->assertSee('Lulus')
        ->assertSee('Benar 3 dari 4 soal')
        ->assertSee('Ulangi Kuis');

    expect(QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->count())->toBe(1);

    $progress = app(CourseProgress::class)->summary($student, $course);
    expect($progress['quizzes_passed'])->toBe(1)
        ->and($progress['percentage'])->toBe(100);
});

it('enforces max attempts, handles double submit, and auto-submits expired attempts', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, ['username' => 'siswa_qt_limit']);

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
        'title' => 'Bab Limit',
    ]);

    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Terbatas',
        'pass_score' => 80,
        'max_attempts' => 1,
        'duration_minutes' => 10,
        'questions' => [
            [
                'body' => 'Ibu kota Indonesia?',
                'options' => [
                    ['body' => 'Jakarta', 'is_correct' => true],
                    ['body' => 'Bandung', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $question = $quiz->questions()->with('options')->firstOrFail();
    $wrongOption = $question->options->firstWhere('is_correct', false);

    $gradeQuiz = app(GradeQuiz::class);
    $attempt = $gradeQuiz->startOrResume($student, $quiz);
    $gradeQuiz->saveAnswer($student, $attempt, $question->id, $wrongOption->id);

    // Simulate duration expiration on the active attempt
    $attempt->update(['started_at' => now()->subMinutes(11)]);

    // Saving a new answer after timeout auto-finalizes the attempt and throws validation error
    /** @var Option $rightOption */
    $rightOption = $question->options->firstWhere('is_correct', true);
    expect(fn () => $gradeQuiz->saveAnswer($student, $attempt->fresh(), $question->id, $rightOption->id))
        ->toThrow(ValidationException::class);

    $finalized = $attempt->fresh();
    expect($finalized->submitted_at)->not->toBeNull()
        ->and($finalized->score)->toBe(0)
        ->and($finalized->passed)->toBeFalse();

    // Starting a second attempt is blocked by max_attempts = 1
    expect(fn () => $gradeQuiz->startOrResume($student, $quiz))
        ->toThrow(ValidationException::class);

    Livewire::test(QuizTaker::class, [
        'tenantId' => $tenant->id,
        'courseId' => $course->id,
        'quizId' => $quiz->id,
    ])
        ->assertSee('Belum Lulus')
        ->assertSee('Batas percobaan habis')
        ->assertDontSee('Ulangi Kuis');
});

it('blocks unenrolled students, staff, cross-tenant users, and mismatched course quizzes', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $tenantB = Tenant::factory()->create(['slug' => 'bimbel-lain']);

    $courseA = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    $otherCourse = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    $moduleA = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $courseA->id, 'title' => 'Bab 1']);
    $otherModule = Module::query()->create(['tenant_id' => $tenantA->id, 'course_id' => $otherCourse->id, 'title' => 'Bab X']);

    $quiz = QuizBuilder::create($moduleA, [
        'title' => 'Kuis 1',
        'pass_score' => 75,
        'questions' => [
            [
                'body' => '1 + 1?',
                'options' => [
                    ['body' => '2', 'is_correct' => true],
                    ['body' => '3', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $otherQuiz = QuizBuilder::create($otherModule, [
        'title' => 'Kuis Lain',
        'pass_score' => 75,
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

    $enrolled = actingAsTenantUser(RoleName::Siswa, $tenantA, ['username' => 'siswa_qt_ok']);
    Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'student_id' => $enrolled->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $draftCourse = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Draft]);
    $draftModule = Module::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $draftCourse->id,
        'title' => 'Bab Draf',
    ]);
    $draftQuiz = QuizBuilder::create($draftModule, [
        'title' => 'Kuis Draf',
        'pass_score' => 75,
        'questions' => [
            [
                'body' => '3 + 3?',
                'options' => [
                    ['body' => '6', 'is_correct' => true],
                    ['body' => '7', 'is_correct' => false],
                ],
            ],
        ],
    ]);
    Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $draftCourse->id,
        'student_id' => $enrolled->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->get("/bimbel-ktn/courses/{$draftCourse->slug}/quizzes/{$draftQuiz->id}")->assertForbidden();

    // Mismatched quiz under courseA -> 404
    $this->get("/bimbel-ktn/courses/{$courseA->slug}/quizzes/{$otherQuiz->id}")->assertNotFound();

    // Unenrolled student -> 403
    actingAsTenantUser(RoleName::Siswa, $tenantA, ['username' => 'siswa_qt_un']);
    $this->get("/bimbel-ktn/courses/{$courseA->slug}/quizzes/{$quiz->id}")->assertForbidden();

    // Guru -> 403
    actingAsTenantUser(RoleName::Guru, $tenantA);
    $this->get("/bimbel-ktn/courses/{$courseA->slug}/quizzes/{$quiz->id}")->assertForbidden();

    // Cross-tenant student -> 403
    actingAsTenantUser(RoleName::Siswa, $tenantB, ['username' => 'siswa_qt_b']);
    $this->get("/bimbel-ktn/courses/{$courseA->slug}/quizzes/{$quiz->id}")->assertForbidden();
});

it('grades through livewire updates without leaking the answer key and ignores a second submit', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-kuis']);
    $student = actingAsTenantUser(RoleName::Siswa, $tenant, ['username' => 'siswa_wire']);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'IPA',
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
    $quiz = QuizBuilder::create($module, [
        'title' => 'Kuis Wire',
        'pass_score' => 75,
        'max_attempts' => 2,
        'duration_minutes' => 20,
        'questions' => [
            [
                'body' => 'Berapa 1 + 1?',
                'options' => [
                    ['body' => 'Dua', 'is_correct' => true],
                    ['body' => 'Tiga', 'is_correct' => false],
                ],
            ],
            [
                'body' => 'Berapa 2 + 2?',
                'options' => [
                    ['body' => 'Empat', 'is_correct' => true],
                    ['body' => 'Lima', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $questions = $quiz->questions()->with('options')->orderBy('position')->orderBy('id')->get()->values();
    $firstCorrect = $questions[0]->options->firstWhere('is_correct', true);
    $secondWrong = $questions[1]->options->firstWhere('is_correct', false);

    $html = $this->get("/bimbel-kuis/courses/{$course->slug}/quizzes/{$quiz->id}")
        ->assertOk()
        ->assertSee('Mulai Kuis')
        ->getContent();

    $snapshot = quizTakerSnapshot($html);
    expect($snapshot)->not->toBeNull();

    [$takingHtml, $snapshot] = quizWireCall($snapshot, 'startAttempt');
    expect($takingHtml)->toContain('Berapa 1 + 1?')
        ->and($takingHtml)->not->toContain('is_correct')
        ->and($takingHtml)->not->toContain('Jawaban Benar')
        ->and($snapshot)->not->toContain('is_correct')
        ->and($snapshot)->not->toContain('correct_option_id');

    [$takingHtml, $snapshot] = quizWireCall($snapshot, 'selectOption', [$questions[0]->id, $firstCorrect->id]);
    expect($takingHtml)->not->toContain('is_correct')
        ->and($takingHtml)->not->toContain('Jawaban Benar')
        ->and($snapshot)->not->toContain('is_correct');

    [$takingHtml, $snapshot] = quizWireCall($snapshot, 'selectOption', [$questions[1]->id, $secondWrong->id]);
    expect($takingHtml)->not->toContain('is_correct');

    [$resultHtml] = quizWireCall($snapshot, 'submitQuiz');
    [$resultHtml] = quizWireCall($snapshot, 'submitQuiz');

    expect($resultHtml)->toContain('Skor Kamu: 50%')
        ->and($resultHtml)->toContain('Belum Lulus')
        ->and(QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->count())->toBe(1);

    $attempt = QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->firstOrFail();
    expect($attempt->score)->toBe(50)
        ->and($attempt->passed)->toBeFalse();

    $progress = app(CourseProgress::class)->summary($student->fresh(), $course->fresh());
    expect($progress['quizzes_passed'])->toBe(0)
        ->and($progress['percentage'])->toBe(0);
});

function quizTakerSnapshot(string $html): ?string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        $data = json_decode($json, true);

        if (str_contains((string) ($data['memo']['name'] ?? ''), 'quiz-taker')) {
            return $json;
        }
    }

    return null;
}

/**
 * @param  list<int>  $params
 * @return array{0: string, 1: string}
 */
function quizWireCall(string $snapshot, string $method, array $params = []): array
{
    $response = test()->postJson('/livewire/update', [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [[
                'path' => '',
                'method' => $method,
                'params' => $params,
            ]],
        ]],
    ])->assertOk();

    $component = $response->json('components.0');
    $html = (string) data_get($component, 'effects.html', '');
    $next = $component['snapshot'] ?? $snapshot;

    if (is_array($next)) {
        $next = json_encode($next);
    }

    return [$html, (string) $next];
}
