<?php

use App\Authorization\RoleName;
use App\Courses\CourseVisibility;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Filament\App\Resources\CourseResource\Pages\CreateCourse;
use App\Filament\App\Resources\CourseResource\Pages\EditCourse;
use App\Filament\App\Resources\CourseResource\Pages\ListCourses;
use App\Filament\App\Resources\CourseResource\Pages\ViewCourse;
use App\Filament\App\Resources\CourseResource\RelationManagers\ModulesRelationManager;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantQuery;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('lets kurikulum create and publish a course and assign a teacher', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $other = Tenant::factory()->create(['slug' => 'bimbel-lain']);
    $guru = courseMember($tenant, RoleName::Guru);
    $foreignGuru = courseMember($other, RoleName::Guru);
    $siswa = courseMember($tenant, RoleName::Siswa);
    $kurikulum = actingAsTenantUser(RoleName::Kurikulum, $tenant);

    $this->get('/bimbel-ktn/admin/courses/create')->assertOk();

    Livewire::test(CreateCourse::class)
        ->fillForm([
            'title' => 'Matematika Dasar',
            'description' => 'Bilangan bulat',
            'status' => CourseStatus::Published->value,
            'cover_path' => UploadedFile::fake()->image('cover.png'),
            'teacher_ids' => [$guru->id],
        ])
        ->set('data.tenant_id', $other->id)
        ->call('create')
        ->assertHasNoFormErrors();

    $course = Course::query()->where('title', 'Matematika Dasar')->first();

    expect($course)->not->toBeNull()
        ->and($course->status)->toBe(CourseStatus::Published)
        ->and($course->tenant_id)->toBe($tenant->id)
        ->and($course->created_by)->toBe($kurikulum->id)
        ->and($course->slug)->toBe('matematika-dasar')
        ->and($course->teachers()->pluck('users.id')->all())->toBe([$guru->id])
        ->and($course->cover_path)->toStartWith(CourseCover::directory($tenant).'/');

    Storage::disk('public')->assertExists((string) $course->cover_path);
    expect(TenantQuery::forTenant(Course::class, $other->id)->where('title', 'Matematika Dasar')->exists())->toBeFalse();

    $draft = Course::factory()->forTenant($tenant)->create([
        'title' => 'Fisika',
        'created_by' => $kurikulum->id,
        'status' => CourseStatus::Draft,
    ]);

    Livewire::test(EditCourse::class, ['record' => $draft->getKey()])
        ->fillForm([
            'title' => 'Fisika Lanjutan',
            'description' => 'Gerak',
            'status' => CourseStatus::Published->value,
            'teacher_ids' => [$guru->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->fresh()->status)->toBe(CourseStatus::Published)
        ->and($draft->fresh()->slug)->toBe('fisika')
        ->and($draft->fresh()->teachers()->pluck('users.id')->all())->toBe([$guru->id]);

    $stillDraft = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kimia',
        'status' => CourseStatus::Draft,
        'created_by' => $kurikulum->id,
    ]);

    Livewire::test(ListCourses::class)
        ->searchTable('Matematika')
        ->assertCanSeeTableRecords([$course])
        ->assertCanNotSeeTableRecords([$draft, $stillDraft]);

    Livewire::test(ListCourses::class)
        ->filterTable('status', CourseStatus::Draft->value)
        ->assertCanSeeTableRecords([$stillDraft])
        ->assertCanNotSeeTableRecords([$course, $draft]);

    Livewire::test(CreateCourse::class)
        ->fillForm([
            'title' => 'Dari luar',
            'description' => null,
            'status' => CourseStatus::Draft->value,
            'teacher_ids' => [$foreignGuru->id],
        ])
        ->call('create')
        ->assertHasFormErrors(['teacher_ids']);

    Livewire::test(CreateCourse::class)
        ->fillForm([
            'title' => 'Bukan guru',
            'description' => null,
            'status' => CourseStatus::Draft->value,
            'teacher_ids' => [$siswa->id],
        ])
        ->call('create')
        ->assertHasFormErrors(['teacher_ids']);

    expect(Course::query()->whereIn('title', ['Dari luar', 'Bukan guru'])->exists())->toBeFalse();
});

it('shows a teacher only the assigned courses and keeps modules read only', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $guru = actingAsTenantUser(RoleName::Guru, $tenant);
    $assigned = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Matematika']);
    $hidden = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Fisika']);
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assigned->id,
        'user_id' => $guru->id,
    ]);
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assigned->id,
        'title' => 'Bab 1',
    ]);
    $otherModule = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $hidden->id,
        'title' => 'Bab lain',
    ]);
    $second = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $assigned->id,
        'title' => 'Bab 2',
    ]);

    expect($guru->can('viewAny', Course::class))->toBeTrue()
        ->and($guru->can('view', $assigned))->toBeTrue()
        ->and($guru->can('view', $hidden))->toBeFalse()
        ->and($guru->can('create', Course::class))->toBeFalse()
        ->and($guru->can('update', $assigned))->toBeFalse()
        ->and($guru->can('delete', $assigned))->toBeFalse()
        ->and($guru->can('view', $module))->toBeTrue()
        ->and($guru->can('view', $otherModule))->toBeFalse()
        ->and($guru->can('create', Module::class))->toBeFalse()
        ->and($guru->can('update', $module))->toBeFalse()
        ->and($guru->can('delete', $module))->toBeFalse()
        ->and($guru->can('reorder', Module::class))->toBeFalse();

    Livewire::test(ListCourses::class)
        ->assertSee('Hanya kursus yang ditugaskan kepada Anda.')
        ->assertCanSeeTableRecords([$assigned])
        ->assertCanNotSeeTableRecords([$hidden])
        ->searchTable('Fisika')
        ->assertCanNotSeeTableRecords([$hidden, $assigned]);

    $this->get('/bimbel-ktn/admin/courses/'.$assigned->id)->assertOk();
    $this->get('/bimbel-ktn/admin/courses/'.$assigned->id.'/edit')->assertForbidden();
    $this->get('/bimbel-ktn/admin/courses/'.$hidden->id)->assertNotFound();
    $this->get('/bimbel-ktn/admin/courses/create')->assertForbidden();

    $before = [$module->fresh()->position, $second->fresh()->position];

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $assigned,
        'pageClass' => ViewCourse::class,
    ])
        ->assertCanSeeTableRecords([$module, $second])
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $module)
        ->assertTableActionHidden('delete', $module)
        ->call('reorderTable', [(string) $second->id, (string) $module->id]);

    expect([$module->fresh()->position, $second->fresh()->position])->toBe($before);
});

it('shows enrolled published courses to students and mentee courses to mentors', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $draft = Course::factory()->forTenant($tenant)->create(['title' => 'Draf', 'status' => CourseStatus::Draft]);
    $published = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Terbit']);
    $other = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Lain']);
    $draftModule = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $draft->id,
        'title' => 'Modul draf',
    ]);
    $publishedModule = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $published->id,
        'title' => 'Modul terbit',
    ]);
    $siswa = courseMember($tenant, RoleName::Siswa);
    $binaan = courseMember($tenant, RoleName::Siswa);
    $mentorUser = courseMember($tenant, RoleName::Mentor);
    MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $mentorUser->id,
        'student_id' => $binaan->id,
    ]);

    foreach ([$draft, $published] as $course) {
        Enrollment::query()->create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'student_id' => $siswa->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_at' => now(),
        ]);
    }

    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $published->id,
        'student_id' => $binaan->id,
        'status' => EnrollmentStatus::Active,
        'enrolled_at' => now(),
    ]);

    $studentQuery = Course::query()->visibleTo($siswa);

    expect(CourseVisibility::studentCanView($draft, enrolled: true))->toBeFalse()
        ->and(CourseVisibility::studentCanView($published, enrolled: true))->toBeTrue()
        ->and(CourseVisibility::studentCanView($published, enrolled: false))->toBeFalse()
        ->and($siswa->can('view', $draft))->toBeFalse()
        ->and($siswa->can('view', $published))->toBeTrue()
        ->and($siswa->can('view', $other))->toBeFalse()
        ->and($siswa->can('view', $draftModule))->toBeFalse()
        ->and($siswa->can('view', $publishedModule))->toBeTrue()
        ->and($studentQuery->pluck('title')->all())->toBe(['Terbit'])
        ->and($studentQuery->getBindings())->toContain(CourseStatus::Published->value);

    test()->actingAs($mentorUser);
    setPermissionsTeamId($tenant->id);
    $mentorUser->unsetRelation('roles');
    $mentorUser->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($tenant);
    TenantContext::set($tenant);

    expect($mentorUser->can('viewAny', Course::class))->toBeTrue()
        ->and($mentorUser->can('view', $published))->toBeTrue()
        ->and($mentorUser->can('view', $draft))->toBeFalse()
        ->and($mentorUser->can('view', $other))->toBeFalse()
        ->and($mentorUser->can('view', $publishedModule))->toBeTrue();

    $super = User::factory()->superAdmin()->create();

    expect($super->can('view', $published))->toBeFalse()
        ->and($super->can('create', Course::class))->toBeFalse();

    Livewire::test(ListCourses::class)
        ->assertSee('Hanya kursus yang diikuti siswa binaan.')
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$draft, $other]);
});

it('lets admin and kurikulum manage modules and keeps the new order', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $other = Tenant::factory()->create();
    $kurikulum = courseMember($tenant, RoleName::Kurikulum);
    $course = Course::factory()->forTenant($tenant)->create(['title' => 'Biologi']);
    $foreign = Course::factory()->forTenant($other)->create();
    $foreignModule = Module::factory()->forTenant($other)->create();
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant);

    expect($admin->can('view', $course))->toBeTrue()
        ->and($admin->can('update', $course))->toBeTrue()
        ->and($admin->can('delete', $course))->toBeTrue()
        ->and($admin->can('view', $foreign))->toBeFalse()
        ->and($admin->can('update', $foreignModule))->toBeFalse()
        ->and($kurikulum->can('create', Course::class))->toBeTrue()
        ->and($kurikulum->can('update', $course))->toBeTrue()
        ->and($kurikulum->can('delete', $course))->toBeTrue()
        ->and($kurikulum->can('create', Module::class))->toBeTrue()
        ->and($kurikulum->can('reorder', Module::class))->toBeTrue()
        ->and($admin->can('reorder', Module::class))->toBeTrue();

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])->callTableAction('create', data: [
        'title' => 'Sel',
    ])->assertHasNoTableActionErrors();

    $first = $course->modules()->where('title', 'Sel')->first();

    expect($first)->not->toBeNull()
        ->and($first->position)->toBe(1)
        ->and($first->tenant_id)->toBe($tenant->id);

    $second = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Jaringan',
    ]);
    $third = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Organ',
    ]);
    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $third->id,
        'type' => MaterialType::Text,
        'title' => 'Ringkasan',
        'body' => 'Teks',
    ]);

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])
        ->call('reorderTable', [(string) $third->id, (string) $first->id, (string) $second->id])
        ->assertCanSeeTableRecords([$first, $second, $third]);

    expect($course->modules()->pluck('title')->all())->toBe(['Organ', 'Sel', 'Jaringan'])
        ->and($third->fresh()->position)->toBe(1)
        ->and($first->fresh()->position)->toBe(2)
        ->and($second->fresh()->position)->toBe(3);

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])
        ->mountTableAction('delete', $third)
        ->assertSee('Materi di dalam modul ini ikut terhapus')
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect(TenantQuery::findAny(Module::class, $third->id))->toBeNull()
        ->and(TenantQuery::findAny(Material::class, $material->id))->toBeNull()
        ->and($course->modules()->pluck('title')->all())->toBe(['Sel', 'Jaringan']);
});

it('saves a module from the panel when the request has no tenant context', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $course = Course::factory()->forTenant($tenant)->create(['title' => 'Fisika']);
    actingAsTenantUser(RoleName::AdminTenant, $tenant);
    TenantContext::forget();

    Livewire::test(ModulesRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])->callTableAction('create', data: [
        'title' => 'Gerak',
    ])->assertHasNoTableActionErrors();

    $module = Module::query()->where('title', 'Gerak')->first();

    expect($module)->not->toBeNull()
        ->and($module->tenant_id)->toBe($tenant->id)
        ->and($module->course_id)->toBe($course->id);
});
