<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Livewire\Student\CoursePlayer;
use App\Materials\MaterialFile;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function playerMember(Tenant $tenant, RoleName $role, array $overrides = []): User
{
    $factory = $role === RoleName::Siswa ? User::factory()->student() : User::factory();

    $user = $factory->create(array_merge([
        'tenant_id' => $tenant->id,
        'email' => $role === RoleName::Siswa ? null : $role->value.'-'.$tenant->id.'-'.fake()->unique()->numerify('####').'@ktn.test',
        'username' => $role === RoleName::Siswa ? 'siswa_'.$tenant->id.'_'.fake()->unique()->numerify('####') : null,
    ], $overrides));
    $user->assignTenantRole($role);

    return $user->fresh();
}

it('renders all three material types and navigates across modules in CoursePlayer', function () {
    Storage::fake(MaterialFile::disk());

    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = playerMember($tenant, RoleName::Siswa);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'IPA Terpadu SMP',
        'status' => CourseStatus::Published,
    ]);

    $module1 = Module::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'title' => 'Bab 1: Pengukuran',
        'position' => 1,
    ]);
    $module2 = Module::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'title' => 'Bab 2: Energi',
        'position' => 2,
    ]);

    $textMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module1->id,
        'type' => MaterialType::Text,
        'title' => 'Ringkasan Besaran Pokok',
        'body' => '<p>Panjang memakai satuan meter.</p><script>alert(1)</script>',
        'position' => 1,
    ]);

    $youtubeMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module1->id,
        'type' => MaterialType::Youtube,
        'title' => 'Video Praktik Pengukuran',
        'youtube_video_id' => 'dQw4w9WgXcQ',
        'position' => 2,
    ]);

    $pdfPath = MaterialFile::directory($tenant).'/modul-energi.pdf';
    Storage::disk(MaterialFile::disk())->put($pdfPath, '%PDF-1.4 energi');

    $pdfMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module2->id,
        'type' => MaterialType::Pdf,
        'title' => 'Lembar Kerja Energi',
        'file_path' => $pdfPath,
        'original_name' => 'lembar-kerja-energi.pdf',
        'position' => 1,
    ]);

    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee(route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]), false);

    $this->actingAs($student)
        ->get(route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]))
        ->assertOk()
        ->assertSee('IPA Terpadu SMP')
        ->assertSee('1. Bab 1: Pengukuran')
        ->assertSee('2. Bab 2: Energi')
        ->assertSee('data-completion-indicator="pending"', false)
        ->assertSee('Panjang memakai satuan meter.')
        ->assertDontSee('<script>alert(1)</script>', false);

    $component = Livewire::actingAs($student)
        ->test(CoursePlayer::class, [
            'tenantId' => $tenant->id,
            'courseId' => $course->id,
        ])
        ->assertSet('materialId', $textMaterial->id)
        ->assertSee('Panjang memakai satuan meter.')
        ->call('nextMaterial')
        ->assertSet('materialId', $youtubeMaterial->id)
        ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
        ->call('nextMaterial')
        ->assertSet('materialId', $pdfMaterial->id)
        ->assertSee(route('tenant.materials.show', ['tenant' => $tenant, 'material' => $pdfMaterial]), false)
        ->assertSee('Buka / Unduh PDF')
        ->call('previousMaterial')
        ->assertSet('materialId', $youtubeMaterial->id)
        ->call('selectMaterial', $textMaterial->id)
        ->assertSet('materialId', $textMaterial->id);

    $this->actingAs($student)
        ->get(route('tenant.materials.show', ['tenant' => $tenant, 'material' => $pdfMaterial]))
        ->assertOk();
});

it('forbids unenrolled, withdrawn, draft, cross-tenant, and staff users from opening the course player', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'bimbel-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'bimbel-b']);

    $enrolledStudent = playerMember($tenantA, RoleName::Siswa);
    $unenrolledStudent = playerMember($tenantA, RoleName::Siswa);
    $withdrawnStudent = playerMember($tenantA, RoleName::Siswa);
    $foreignStudent = playerMember($tenantB, RoleName::Siswa);
    $guru = playerMember($tenantA, RoleName::Guru);

    $publishedCourse = Course::factory()->forTenant($tenantA)->create([
        'status' => CourseStatus::Published,
    ]);
    $draftCourse = Course::factory()->forTenant($tenantA)->create([
        'status' => CourseStatus::Draft,
    ]);

    Enrollment::factory()->forTenant($tenantA)->create([
        'course_id' => $publishedCourse->id,
        'student_id' => $enrolledStudent->id,
        'status' => EnrollmentStatus::Active,
    ]);
    Enrollment::factory()->forTenant($tenantA)->create([
        'course_id' => $publishedCourse->id,
        'student_id' => $withdrawnStudent->id,
        'status' => EnrollmentStatus::Withdrawn,
    ]);
    Enrollment::factory()->forTenant($tenantA)->create([
        'course_id' => $draftCourse->id,
        'student_id' => $enrolledStudent->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $publishedUrl = route('tenant.courses.show', ['tenant' => $tenantA, 'course' => $publishedCourse]);
    $draftUrl = route('tenant.courses.show', ['tenant' => $tenantA, 'course' => $draftCourse]);

    $this->actingAs($unenrolledStudent)->get($publishedUrl)->assertForbidden();
    $this->actingAs($withdrawnStudent)->get($publishedUrl)->assertForbidden();
    $this->actingAs($foreignStudent)->get($publishedUrl)->assertForbidden();
    $this->actingAs($guru)->get($publishedUrl)->assertForbidden();
    $this->actingAs($enrolledStudent)->get($draftUrl)->assertForbidden();

    $this->actingAs($unenrolledStudent);
    Livewire::test(CoursePlayer::class, [
        'tenantId' => $tenantA->id,
        'courseId' => $publishedCourse->id,
    ])->assertForbidden();

    $this->actingAs($enrolledStudent);
    Livewire::test(CoursePlayer::class, [
        'tenantId' => $tenantA->id,
        'courseId' => $draftCourse->id,
    ])->assertForbidden();
});

it('shows friendly empty state when an enrolled published course has no modules yet', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = playerMember($tenant, RoleName::Siswa);
    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kursus Baru',
        'status' => CourseStatus::Published,
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->actingAs($student)
        ->get(route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]))
        ->assertOk()
        ->assertSee('Kursus Baru')
        ->assertSee('Belum ada modul');
});

it('marks a material complete through a real livewire request and stays idempotent', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-player']);
    $student = playerMember($tenant, RoleName::Siswa, ['username' => 'siswa.player']);
    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kursus Livewire',
        'status' => CourseStatus::Published,
    ]);
    $module = Module::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'title' => 'Bab 1',
    ]);
    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Catatan',
        'body' => '<p>Isi catatan.</p>',
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->actingAs($student);

    $html = $this->get(route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]))
        ->assertOk()
        ->assertSee('Isi catatan.')
        ->getContent();

    $snapshot = null;

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        $data = json_decode($json, true);

        if (str_contains((string) ($data['memo']['name'] ?? ''), 'course-player')) {
            $snapshot = $json;
        }
    }

    expect($snapshot)->not->toBeNull();

    $call = [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [[
                'path' => '',
                'method' => 'markCompleted',
                'params' => [],
            ]],
        ]],
    ];

    $this->postJson('/livewire/update', $call)->assertOk();
    $this->postJson('/livewire/update', $call)->assertOk();

    expect(MaterialCompletion::query()
        ->where('material_id', $material->id)
        ->where('student_id', $student->id)
        ->count())->toBe(1);
});
