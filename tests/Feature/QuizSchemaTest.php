<?php

use App\Authorization\RoleName;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Module;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\Tenancy\TenantMismatchException;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function quizMember(Tenant $tenant, RoleName $role): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create([
        'tenant_id' => $tenant->id,
        'email' => $role === RoleName::Siswa ? null : $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('####').'@ktn.test',
        'username' => $role === RoleName::Siswa ? 'siswa_'.$tenant->id.'_'.fake()->unique()->numerify('####') : null,
    ]);
    $user->assignTenantRole($role);

    return $user->fresh();
}

it('creates quizzes, ordered questions, options, attempts, and answers with full relations', function () {
    $tenant = Tenant::factory()->create();
    $course = Course::factory()->forTenant($tenant)->create();
    $module = Module::factory()->forTenant($tenant)->create(['course_id' => $course->id]);
    $student = quizMember($tenant, RoleName::Siswa);

    $quiz = Quiz::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'title' => 'Kuis Pecahan Minggu 1',
        'pass_score' => 80,
        'max_attempts' => 2,
        'duration_minutes' => 20,
    ]);

    $q1 = Question::createWithOptions($quiz, 'Berapa 1/2 + 1/2?', [
        ['body' => '1', 'is_correct' => true],
        ['body' => '2', 'is_correct' => false],
        ['body' => '1/4', 'is_correct' => false],
    ]);

    $q2 = Question::createWithOptions($quiz, 'Berapa 3 x 4?', [
        ['body' => '7', 'is_correct' => false],
        ['body' => '12', 'is_correct' => true],
    ]);

    $attempt = QuizAttempt::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'student_id' => $student->id,
        'score' => 100,
        'passed' => true,
        'started_at' => now()->subMinutes(5),
        'submitted_at' => now(),
    ]);

    $correctOptionQ1 = $q1->options()->where('is_correct', true)->firstOrFail();
    $wrongOptionQ2 = $q2->options()->where('is_correct', false)->firstOrFail();

    $answer1 = AttemptAnswer::query()->create([
        'tenant_id' => $tenant->id,
        'attempt_id' => $attempt->id,
        'question_id' => $q1->id,
        'option_id' => $correctOptionQ1->id,
    ]);

    $answer2 = AttemptAnswer::query()->create([
        'tenant_id' => $tenant->id,
        'attempt_id' => $attempt->id,
        'question_id' => $q2->id,
        'option_id' => $wrongOptionQ2->id,
    ]);

    expect($module->quizzes()->pluck('id')->all())->toBe([$quiz->id])
        ->and($quiz->module->is($module))->toBeTrue()
        ->and($quiz->tenant->is($tenant))->toBeTrue()
        ->and($quiz->questions->pluck('id')->all())->toBe([$q1->id, $q2->id])
        ->and($q1->position)->toBe(1)
        ->and($q2->position)->toBe(2)
        ->and($q1->options)->toHaveCount(3)
        ->and($q2->options)->toHaveCount(2)
        ->and($quiz->attempts()->pluck('id')->all())->toBe([$attempt->id])
        ->and($attempt->student->is($student))->toBeTrue()
        ->and($attempt->answers->pluck('id')->all())->toBe([$answer1->id, $answer2->id])
        ->and($answer1->is_correct)->toBeTrue()
        ->and($answer2->is_correct)->toBeFalse()
        ->and($answer1->option->is($correctOptionQ1))->toBeTrue();
});

it('requires 2 to 5 options and exactly one correct answer per question', function () {
    $tenant = Tenant::factory()->create();
    $quiz = Quiz::factory()->forTenant($tenant)->create();

    // 0 jawaban benar ditolak dan tidak meninggalkan soal parsial
    expect(fn () => Question::createWithOptions($quiz, 'Soal tanpa jawaban benar', [
        ['body' => 'Opsi A', 'is_correct' => false],
        ['body' => 'Opsi B', 'is_correct' => false],
    ]))->toThrow(ValidationException::class);

    // 2 jawaban benar ditolak
    expect(fn () => Question::createWithOptions($quiz, 'Soal dua jawaban benar', [
        ['body' => 'Opsi A', 'is_correct' => true],
        ['body' => 'Opsi B', 'is_correct' => true],
    ]))->toThrow(ValidationException::class);

    // Kurang dari 2 opsi atau lebih dari 5 opsi ditolak
    expect(fn () => Question::createWithOptions($quiz, 'Satu opsi', [
        ['body' => 'Opsi A', 'is_correct' => true],
    ]))->toThrow(ValidationException::class);

    expect(fn () => Question::createWithOptions($quiz, 'Enam opsi', [
        ['body' => 'A', 'is_correct' => true],
        ['body' => 'B', 'is_correct' => false],
        ['body' => 'C', 'is_correct' => false],
        ['body' => 'D', 'is_correct' => false],
        ['body' => 'E', 'is_correct' => false],
        ['body' => 'F', 'is_correct' => false],
    ]))->toThrow(ValidationException::class);

    expect($quiz->questions()->count())->toBe(0);

    // Soal valid dapat dibuat, lalu manipulasi langsung yang melanggar 1 jawaban benar juga ditolak
    $question = Question::createWithOptions($quiz, 'Ibu kota Indonesia?', [
        ['body' => 'Jakarta', 'is_correct' => true],
        ['body' => 'Bandung', 'is_correct' => false],
        ['body' => 'Surabaya', 'is_correct' => false],
    ]);

    $correctOption = $question->options()->where('is_correct', true)->firstOrFail();

    expect(fn () => Option::query()->create([
        'tenant_id' => $tenant->id,
        'question_id' => $question->id,
        'body' => 'Medan',
        'is_correct' => true,
    ]))->toThrow(ValidationException::class);

    expect(fn () => $correctOption->update(['is_correct' => false]))
        ->toThrow(ValidationException::class);

    expect(fn () => $correctOption->delete())
        ->toThrow(ValidationException::class);

    // Sync atomik tetap dapat memindahkan jawaban benar ke opsi baru yang valid
    $synced = $question->syncOptions([
        ['body' => 'Jakarta', 'is_correct' => false],
        ['body' => 'Nusantara', 'is_correct' => true],
    ]);

    expect($synced)->toHaveCount(2)
        ->and($question->options()->where('is_correct', true)->value('body'))->toBe('Nusantara');

    // Soal tidak bisa disimpan di luar penulis atomik, jadi tidak ada baris tanpa jawaban benar
    expect(fn () => Question::query()->create([
        'tenant_id' => $tenant->id,
        'quiz_id' => $quiz->id,
        'body' => 'Soal telanjang',
    ]))->toThrow(ValidationException::class);

    expect($quiz->questions()->where('body', 'Soal telanjang')->exists())->toBeFalse();

    $full = Question::createWithOptions($quiz, 'Lima pilihan?', [
        ['body' => 'A', 'is_correct' => true],
        ['body' => 'B', 'is_correct' => false],
        ['body' => 'C', 'is_correct' => false],
        ['body' => 'D', 'is_correct' => false],
        ['body' => 'E', 'is_correct' => false],
    ]);

    expect(fn () => Option::query()->create([
        'tenant_id' => $tenant->id,
        'question_id' => $full->id,
        'body' => 'F',
        'is_correct' => false,
    ]))->toThrow(ValidationException::class);

    expect($full->options()->count())->toBe(5);

    $pair = Question::createWithOptions($quiz, 'Dua pilihan?', [
        ['body' => 'Benar', 'is_correct' => true],
        ['body' => 'Salah', 'is_correct' => false],
    ]);
    $wrong = $pair->options()->where('is_correct', false)->firstOrFail();

    expect(fn () => $wrong->delete())->toThrow(ValidationException::class)
        ->and($pair->options()->count())->toBe(2)
        ->and($pair->options()->where('is_correct', true)->count())->toBe(1);
});

it('isolates quiz data per tenant and blocks cross-tenant references', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $courseA = Course::factory()->forTenant($tenantA)->create();
    $moduleA = Module::factory()->forTenant($tenantA)->create(['course_id' => $courseA->id]);
    $quizA = Quiz::factory()->forTenant($tenantA)->create(['module_id' => $moduleA->id]);
    $questionA = Question::factory()->forTenant($tenantA)->create(['quiz_id' => $quizA->id]);
    $studentA = quizMember($tenantA, RoleName::Siswa);
    $attemptA = QuizAttempt::factory()->forTenant($tenantA)->create([
        'quiz_id' => $quizA->id,
        'student_id' => $studentA->id,
    ]);

    $courseB = Course::factory()->forTenant($tenantB)->create();
    $moduleB = Module::factory()->forTenant($tenantB)->create(['course_id' => $courseB->id]);
    $quizB = Quiz::factory()->forTenant($tenantB)->create(['module_id' => $moduleB->id]);
    $questionB = Question::factory()->forTenant($tenantB)->create(['quiz_id' => $quizB->id]);
    $studentB = quizMember($tenantB, RoleName::Siswa);
    $guruA = quizMember($tenantA, RoleName::Guru);

    // Isolasi query saat TenantContext aktif
    TenantContext::set($tenantA);

    expect(Quiz::query()->pluck('id')->all())->toBe([$quizA->id])
        ->and(Question::query()->pluck('id')->all())->toBe([$questionA->id])
        ->and(QuizAttempt::query()->pluck('id')->all())->toBe([$attemptA->id])
        ->and(Option::query()->where('question_id', $questionB->id)->count())->toBe(0);

    expect(fn () => Quiz::query()->create([
        'tenant_id' => $tenantB->id,
        'module_id' => $moduleB->id,
        'title' => 'Lintas Konteks',
    ]))->toThrow(TenantMismatchException::class);

    TenantContext::forget();

    // Penolakan referensi lintas tenant dan non-siswa
    expect(fn () => Quiz::query()->create([
        'tenant_id' => $tenantA->id,
        'module_id' => $moduleB->id,
        'title' => 'Modul B di A',
    ]))->toThrow(ValidationException::class);

    expect(fn () => Question::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quizB->id,
        'body' => 'Soal silang',
    ]))->toThrow(ValidationException::class);

    expect(fn () => QuizAttempt::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quizA->id,
        'student_id' => $studentB->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => QuizAttempt::query()->create([
        'tenant_id' => $tenantA->id,
        'quiz_id' => $quizA->id,
        'student_id' => $guruA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => AttemptAnswer::query()->create([
        'tenant_id' => $tenantA->id,
        'attempt_id' => $attemptA->id,
        'question_id' => $questionB->id,
        'option_id' => $questionB->options()->firstOrFail()->id,
    ]))->toThrow(ValidationException::class);
});

it('cleans up quiz children when a module is deleted and rejects duplicate attempt answers', function () {
    $tenant = Tenant::factory()->create();
    $module = Module::factory()->forTenant($tenant)->create();
    $quiz = Quiz::factory()->forTenant($tenant)->create(['module_id' => $module->id]);
    $question = Question::factory()->forTenant($tenant)->create(['quiz_id' => $quiz->id]);
    $attempt = QuizAttempt::factory()->forTenant($tenant)->create(['quiz_id' => $quiz->id]);
    $option = $question->options()->firstOrFail();

    AttemptAnswer::query()->create([
        'tenant_id' => $tenant->id,
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'option_id' => $option->id,
    ]);

    expect(fn () => AttemptAnswer::query()->create([
        'tenant_id' => $tenant->id,
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'option_id' => $option->id,
    ]))->toThrow(ValidationException::class);

    $module->delete();

    expect(Quiz::query()->count())->toBe(0)
        ->and(Question::query()->count())->toBe(0)
        ->and(Option::query()->count())->toBe(0)
        ->and(QuizAttempt::query()->count())->toBe(0)
        ->and(AttemptAnswer::query()->count())->toBe(0);
});

it('rolls the quiz migration back and forward cleanly', function () {
    $path = 'database/migrations/2026_12_11_180000_create_quiz_tables.php';

    Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);

    expect(Schema::hasTable('quizzes'))->toBeFalse()
        ->and(Schema::hasTable('questions'))->toBeFalse()
        ->and(Schema::hasTable('options'))->toBeFalse()
        ->and(Schema::hasTable('quiz_attempts'))->toBeFalse()
        ->and(Schema::hasTable('attempt_answers'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $path, '--force' => true]);

    expect(Schema::hasTable('quizzes'))->toBeTrue()
        ->and(Schema::hasTable('questions'))->toBeTrue()
        ->and(Schema::hasTable('options'))->toBeTrue()
        ->and(Schema::hasTable('quiz_attempts'))->toBeTrue()
        ->and(Schema::hasTable('attempt_answers'))->toBeTrue();
});
