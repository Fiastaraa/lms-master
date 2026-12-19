<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Livewire\Student\MyCourses;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantLogo;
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

function studentUiMember(Tenant $tenant, RoleName $role, array $overrides = []): User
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

it('renders tenant logo slot, brand css tokens, and username text login field', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create([
        'slug' => 'bimbel-ktn',
        'name' => 'Bimbel KTN',
        'primary_color' => '#2563EB',
        'secondary_color' => '#10B981',
    ]);

    $logoPath = TenantLogo::directory($tenant).'/logo.png';
    Storage::disk('public')->put($logoPath, 'fake-png');
    $tenant->update(['logo_path' => $logoPath]);

    $this->get(route('tenant.login', $tenant))
        ->assertOk()
        ->assertSee('Bimbel KTN')
        ->assertSee('data-tenant-logo-slot', false)
        ->assertSee($logoPath)
        ->assertSee('--brand-primary: #2563EB', false)
        ->assertSee('--brand-secondary: #10B981', false)
        ->assertSee('type="text"', false)
        ->assertDontSee('type="email"', false);
});

it('shows only published enrolled courses with module count and progress placeholder to the student', function () {
    $tenant = Tenant::factory()->create([
        'slug' => 'bimbel-ktn',
        'primary_color' => '#1D4ED8',
        'secondary_color' => '#0EA5E9',
    ]);
    $otherTenant = Tenant::factory()->create(['slug' => 'bimbel-lain']);

    $student = studentUiMember($tenant, RoleName::Siswa, [
        'name' => 'Siti Aminah',
        'username' => 'siti.aminah',
    ]);
    $otherStudent = studentUiMember($tenant, RoleName::Siswa);
    $guru = studentUiMember($tenant, RoleName::Guru, ['name' => 'Pak Anton']);

    $enrolledPublished = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika SMP TKA',
        'description' => 'Belajar bilangan dan aljabar.',
        'status' => CourseStatus::Published,
    ]);
    $firstModule = Module::factory()->forTenant($tenant)->create(['course_id' => $enrolledPublished->id]);
    Module::factory()->forTenant($tenant)->create(['course_id' => $enrolledPublished->id]);
    Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $firstModule->id,
        'type' => MaterialType::Text,
        'title' => 'Catatan Bilangan',
        'body' => '<p>Halo siswa.</p>',
    ]);
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $enrolledPublished->id,
        'user_id' => $guru->id,
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $enrolledPublished->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $enrolledDraft = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kursus Draft Tersembunyi',
        'status' => CourseStatus::Draft,
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $enrolledDraft->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $withdrawnCourse = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kursus Keluar',
        'status' => CourseStatus::Published,
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $withdrawnCourse->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Withdrawn,
    ]);

    $unenrolledCourse = Course::factory()->forTenant($tenant)->create([
        'title' => 'Kursus Siswa Lain',
        'status' => CourseStatus::Published,
    ]);
    Enrollment::factory()->forTenant($tenant)->create([
        'course_id' => $unenrolledCourse->id,
        'student_id' => $otherStudent->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $foreignCourse = Course::factory()->forTenant($otherTenant)->create([
        'title' => 'Kursus Tenant Sebelah',
        'status' => CourseStatus::Published,
    ]);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'siti.aminah',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Halo, Siti Aminah')
        ->assertSee('Kursus Saya')
        ->assertSee('1 kursus')
        ->assertSee('Matematika SMP TKA')
        ->assertSee('2 modul')
        ->assertSee('1 materi')
        ->assertSee('Guru: Pak Anton')
        ->assertSee('Progres belajar')
        ->assertSee('0%')
        ->assertDontSee('Kursus Draft Tersembunyi')
        ->assertDontSee('Kursus Keluar')
        ->assertDontSee('Kursus Siswa Lain')
        ->assertDontSee('Kursus Tenant Sebelah');

    Livewire::actingAs($student)
        ->test(MyCourses::class, ['tenantId' => $tenant->id])
        ->assertSee('Matematika SMP TKA')
        ->assertDontSee('Kursus Draft Tersembunyi')
        ->assertDontSee('Kursus Tenant Sebelah');
});

it('shows friendly empty state when student has no enrolled courses', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $student = studentUiMember($tenant, RoleName::Siswa);

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Belum ada kursus aktif');
});

it('blocks non-students, cross-tenant students, and renders friendly 403 and 404 pages', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'bimbel-a', 'name' => 'Bimbel A']);
    $tenantB = Tenant::factory()->create(['slug' => 'bimbel-b', 'name' => 'Bimbel B']);

    $studentA = studentUiMember($tenantA, RoleName::Siswa);
    $guruA = studentUiMember($tenantA, RoleName::Guru);
    $rolelessA = User::factory()->student()->create(['tenant_id' => $tenantA->id]);

    // Unauthenticated diarahkan ke halaman login tenant
    $this->get(route('tenant.home', $tenantA))
        ->assertRedirect(route('tenant.login', $tenantA));

    // User tanpa role siswa atau dari tenant lain mendapat halaman 403 ramah
    $this->actingAs($rolelessA)
        ->get(route('tenant.home', $tenantA))
        ->assertForbidden()
        ->assertSee('403')
        ->assertSee('Akses tidak diizinkan')
        ->assertSee('Kembali ke beranda');

    $this->actingAs($studentA)
        ->get(route('tenant.home', $tenantB))
        ->assertForbidden()
        ->assertSee('403')
        ->assertSee('Akses tidak diizinkan');

    // Komponen Livewire MyCourses juga menolak staf dan siswa tenant lain
    $this->actingAs($guruA);
    Livewire::test(MyCourses::class, ['tenantId' => $tenantA->id])
        ->assertForbidden();

    $this->actingAs($studentA);
    Livewire::test(MyCourses::class, ['tenantId' => $tenantB->id])
        ->assertForbidden();

    // Slug tenant tidak dikenal menampilkan halaman 404 ramah
    $this->get('/tenant-tidak-ada/login')
        ->assertNotFound()
        ->assertSee('404')
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('Kembali ke beranda');
});

it('opens kursus saya through a real livewire request', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-siswa']);
    $student = studentUiMember($tenant, RoleName::Siswa, ['username' => 'siswa.livewire']);

    $this->actingAs($student);

    $html = $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->getContent();

    $snapshot = null;

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        $data = json_decode($json, true);

        if (str_contains((string) ($data['memo']['name'] ?? ''), 'my-courses')) {
            $snapshot = $json;
        }
    }

    expect($snapshot)->not->toBeNull();

    $this->postJson('/livewire/update', [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [],
        ]],
    ])->assertOk();
});
