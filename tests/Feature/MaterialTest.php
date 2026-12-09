<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Filament\App\Resources\CourseResource\Pages\ManageMaterials;
use App\Filament\App\Resources\CourseResource\RelationManagers\MaterialsRelationManager;
use App\Materials\MaterialAccess;
use App\Materials\MaterialFile;
use App\Materials\PhpUploadLimit;
use App\Materials\RichText;
use App\Materials\StorageQuota;
use App\Materials\YoutubeUrl;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\TenantContext;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantLogo;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('extracts a youtube id from watch, short, and embed links and embeds it safely', function () {
    $id = 'dQw4w9WgXcQ';

    expect(YoutubeUrl::extract('https://www.youtube.com/watch?v='.$id.'&t=12s'))->toBe($id)
        ->and(YoutubeUrl::extract('https://youtu.be/'.$id))->toBe($id)
        ->and(YoutubeUrl::extract('https://www.youtube.com/embed/'.$id))->toBe($id)
        ->and(YoutubeUrl::extract('https://www.youtube.com/shorts/'.$id))->toBe($id)
        ->and(YoutubeUrl::extract('https://example.com/watch?v='.$id))->toBeNull()
        ->and(YoutubeUrl::extract('bukan tautan'))->toBeNull();

    $html = view('components.youtube-embed', ['videoId' => $id])->render();

    expect($html)->toContain('https://www.youtube-nocookie.com/embed/'.$id)
        ->and($html)->not->toContain('youtube.com/embed')
        ->and(view('components.youtube-embed', ['videoId' => 'pendek'])->render())->not->toContain('iframe');
});

it('strips dangerous html from text materials', function () {
    $clean = app(RichText::class)->clean('<p>Halo</p><script>alert(1)</script><a href="javascript:alert(1)">klik</a>');

    expect($clean)->toContain('Halo')
        ->and($clean)->not->toContain('<script')
        ->and($clean)->not->toContain('javascript:');
});

it('lets an assigned teacher manage materials and keeps kurikulum read only', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $guru = actingAsTenantUser(RoleName::Guru, $tenant);
    $kurikulum = courseMember($tenant, RoleName::Kurikulum);
    $course = Course::factory()->forTenant($tenant)->create(['title' => 'Fisika']);
    $hidden = Course::factory()->forTenant($tenant)->create(['title' => 'Kimia']);
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab 1',
    ]);
    $other = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $hidden->id,
        'title' => 'Bab lain',
    ]);

    $this->get('/bimbel-ktn/admin/courses/'.$course->id.'/modules/'.$module->id.'/materials')->assertOk();
    $this->get('/bimbel-ktn/admin/courses/'.$hidden->id.'/modules/'.$other->id.'/materials')->assertNotFound();

    expect($guru->can('create', Material::class))->toBeFalse()
        ->and($guru->can('create', [Material::class, $module]))->toBeTrue()
        ->and($guru->can('create', [Material::class, $other]))->toBeFalse()
        ->and($kurikulum->can('create', [Material::class, $module]))->toBeFalse()
        ->and(app(MaterialAccess::class)->canCreate($kurikulum, $module))->toBeFalse()
        ->and(app(MaterialAccess::class)->canCreate($guru, $module))->toBeTrue()
        ->and(app(MaterialAccess::class)->canCreate($guru, $other))->toBeFalse();

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Text->value,
            'title' => 'Catatan',
            'body' => '<p>Halo</p><script>alert(1)</script>',
        ])
        ->assertHasNoTableActionErrors();

    $text = Material::query()->where('title', 'Catatan')->first();

    expect($text)->not->toBeNull()
        ->and($text->body)->toContain('Halo')
        ->and($text->body)->not->toContain('<script')
        ->and($text->position)->toBe(1);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Youtube->value,
            'title' => 'Rusak',
            'youtube_url' => 'https://example.com/watch?v=dQw4w9WgXcQ',
        ])
        ->assertHasTableActionErrors(['youtube_url']);

    expect(Material::query()->where('title', 'Rusak')->exists())->toBeFalse();

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Youtube->value,
            'title' => 'Video',
            'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ',
        ])
        ->assertHasNoTableActionErrors();

    $video = Material::query()->where('title', 'Video')->first();

    expect($video->youtube_video_id)->toBe('dQw4w9WgXcQ')
        ->and($video->position)->toBe(2)
        ->and(view('components.youtube-embed', ['videoId' => $video->youtube_video_id])->render())
        ->toContain('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');

    $third = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'type' => MaterialType::Text,
        'title' => 'Latihan',
        'body' => 'Soal',
    ]);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])->call('reorderTable', [(string) $third->id, (string) $text->id, (string) $video->id]);

    expect($module->materials()->pluck('title')->all())->toBe(['Latihan', 'Catatan', 'Video']);

    actingAsTenantUser(RoleName::Kurikulum, $tenant);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])->assertTableActionHidden('create');
});

it('stores a private pdf and only streams it to enrolled students and allowed staff', function () {
    Storage::fake('local');
    Storage::fake('public');

    $plan = Plan::factory()->create([
        'max_upload_mb' => 20,
        'storage_quota_mb' => 5120,
    ]);
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn', 'plan_id' => $plan->id]);
    $other = Tenant::factory()->create(['slug' => 'bimbel-lain']);
    $admin = courseMember($tenant, RoleName::AdminTenant);
    $kurikulum = courseMember($tenant, RoleName::Kurikulum);
    $guru = courseMember($tenant, RoleName::Guru);
    $guruLain = courseMember($tenant, RoleName::Guru);
    $mentor = courseMember($tenant, RoleName::Mentor);
    $siswa = courseMember($tenant, RoleName::Siswa);
    $asing = courseMember($other, RoleName::Siswa);
    $course = Course::factory()->forTenant($tenant)->published()->create();
    $draft = Course::factory()->forTenant($tenant)->create(['status' => CourseStatus::Draft]);
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab',
    ]);
    $draftModule = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $draft->id,
        'title' => 'Draf',
    ]);
    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'student_id' => $siswa->id,
        'status' => EnrollmentStatus::Active,
        'enrolled_at' => now(),
    ]);
    $binaan = courseMember($tenant, RoleName::Siswa);
    MentorAssignment::query()->create([
        'tenant_id' => $tenant->id,
        'mentor_id' => $mentor->id,
        'student_id' => $binaan->id,
    ]);
    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'student_id' => $binaan->id,
        'status' => EnrollmentStatus::Active,
        'enrolled_at' => now(),
    ]);

    actingAsTenantUser(RoleName::AdminTenant, $tenant, ['email' => 'admin-pdf-'.$tenant->id.'@ktn.test']);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Pdf->value,
            'title' => 'Lembar',
            'file_path' => UploadedFile::fake()->create('lembar kerja.pdf', 20, 'application/pdf'),
        ])
        ->assertHasNoTableActionErrors();

    $material = Material::query()->where('title', 'Lembar')->first();

    expect($material)->not->toBeNull()
        ->and($material->file_path)->toStartWith(MaterialFile::directory($tenant).'/')
        ->and($material->original_name)->toBe('lembar kerja.pdf')
        ->and($material->file_size)->toBeGreaterThan(0)
        ->and(Storage::disk('local')->exists($material->file_path))->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $url = route('tenant.materials.show', ['tenant' => $tenant, 'material' => $material->id]);

    $this->actingAs($siswa)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get($url)->assertOk();
    $this->actingAs($kurikulum)->get($url)->assertOk();
    $this->actingAs($guru)->get($url)->assertOk();
    $this->actingAs($guruLain)->get($url)->assertForbidden();
    $this->actingAs($mentor)->get($url)->assertOk();

    $enrollment = Enrollment::query()->where('student_id', $siswa->id)->where('course_id', $course->id)->first();
    $enrollment->forceFill(['status' => EnrollmentStatus::Withdrawn])->save();

    $this->actingAs($siswa)->get($url)->assertForbidden();

    $belum = courseMember($tenant, RoleName::Siswa);
    $this->actingAs($belum)->get($url)->assertForbidden();

    $enrollment->forceFill(['status' => EnrollmentStatus::Active])->save();

    $this->actingAs($asing)->get(route('tenant.materials.show', ['tenant' => $tenant, 'material' => $material->id]))
        ->assertForbidden();

    $this->get('/storage/'.$material->file_path)->assertForbidden();

    $draftFile = MaterialFile::directory($tenant).'/draf.pdf';
    Storage::disk('local')->put($draftFile, 'draf');
    $draftMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $draftModule->id,
        'type' => MaterialType::Pdf,
        'title' => 'Draf PDF',
        'file_path' => $draftFile,
        'original_name' => 'draf.pdf',
    ]);
    Enrollment::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $draft->id,
        'student_id' => $siswa->id,
        'status' => EnrollmentStatus::Active,
        'enrolled_at' => now(),
    ]);

    $this->actingAs($siswa)->get(route('tenant.materials.show', ['tenant' => $tenant, 'material' => $draftMaterial->id]))
        ->assertForbidden();
    $this->actingAs($admin)->get(route('tenant.materials.show', ['tenant' => $tenant, 'material' => $draftMaterial->id]))
        ->assertOk();
});

it('rejects an oversized pdf and a pdf that would exceed the storage quota with different messages', function () {
    Storage::fake('local');
    Storage::fake('public');

    $plan = Plan::factory()->create([
        'max_upload_mb' => 1,
        'storage_quota_mb' => 20,
    ]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id]);
    $quota = app(StorageQuota::class);

    expect($quota->rejection($tenant, 1200 * 1024))->toContain('batas unggah paket')
        ->and($quota->rejection($tenant, 1200 * 1024))->not->toContain('Kuota penyimpanan')
        ->and($quota->rejection($tenant, PhpUploadLimit::maxBytes() + 1))->toContain('batas PHP')
        ->and(PhpUploadLimit::messageFor(UPLOAD_ERR_INI_SIZE))->toContain('upload_max_filesize');

    $course = Course::factory()->forTenant($tenant)->create();
    actingAsTenantUser(RoleName::AdminTenant, $tenant);
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab',
    ]);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Pdf->value,
            'title' => 'Terlalu besar',
            'file_path' => UploadedFile::fake()->create('besar.pdf', 1200, 'application/pdf'),
        ])
        ->assertHasTableActionErrors(['file_path']);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $module,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Pdf->value,
            'title' => 'Bukan PDF',
            'file_path' => UploadedFile::fake()->create('catatan.txt', 4, 'text/plain'),
        ])
        ->assertHasTableActionErrors(['file_path']);

    expect(Material::query()->where('title', 'Terlalu besar')->exists())->toBeFalse()
        ->and(Material::query()->where('title', 'Bukan PDF')->exists())->toBeFalse();

    $postMax = PhpUploadLimit::iniToBytes((string) ini_get('post_max_size'));
    $this->call('POST', '/unggah-terlalu-besar', [], [], [], [
        'CONTENT_LENGTH' => (string) ($postMax + 1),
    ])->assertStatus(413)->assertSee('batas PHP');

    TenantContext::forget();

    $tight = Plan::factory()->create([
        'max_upload_mb' => 20,
        'storage_quota_mb' => 1,
    ]);
    $fullTenant = Tenant::factory()->create(['plan_id' => $tight->id, 'slug' => 'bimbel-penuh']);
    $fullCourse = Course::factory()->forTenant($fullTenant)->create();
    $fullModule = Module::query()->create([
        'tenant_id' => $fullTenant->id,
        'course_id' => $fullCourse->id,
        'title' => 'Penuh',
    ]);
    $existing = Material::query()->create([
        'tenant_id' => $fullTenant->id,
        'module_id' => $fullModule->id,
        'type' => MaterialType::Text,
        'title' => 'Pengisi',
        'body' => 'Ada',
    ]);
    $existing->forceFill([
        'type' => MaterialType::Pdf,
        'file_size' => 900 * 1024,
        'file_path' => null,
    ])->saveQuietly();

    expect($quota->rejection($fullTenant, 200 * 1024))->toContain('Kuota penyimpanan')
        ->and($quota->rejection($fullTenant, 200 * 1024))->not->toContain('batas unggah paket');

    actingAsTenantUser(RoleName::AdminTenant, $fullTenant);

    Livewire::test(MaterialsRelationManager::class, [
        'ownerRecord' => $fullModule,
        'pageClass' => ManageMaterials::class,
    ])
        ->callTableAction('create', data: [
            'type' => MaterialType::Pdf->value,
            'title' => 'Tidak muat',
            'file_path' => UploadedFile::fake()->create('muat.pdf', 200, 'application/pdf'),
        ])
        ->assertHasTableActionErrors(['file_path']);

    expect(Material::query()->where('title', 'Tidak muat')->exists())->toBeFalse();

    $logo = TenantLogo::directory($fullTenant).'/logo.png';
    Storage::disk('public')->put($logo, str_repeat('a', 50 * 1024));
    $fullTenant->forceFill(['logo_path' => $logo])->saveQuietly();
    $cover = CourseCover::directory($fullTenant).'/cover.png';
    Storage::disk('public')->put($cover, str_repeat('b', 50 * 1024));
    $fullCourse->forceFill(['cover_path' => $cover])->saveQuietly();

    expect($quota->usedBytes($fullTenant))->toBeGreaterThan(900 * 1024);
});

it('opens the material form through a real livewire request', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-materi']);
    $course = Course::factory()->forTenant($tenant)->create();
    $module = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bab',
    ]);
    actingAsTenantUser(RoleName::AdminTenant, $tenant);

    $html = $this->get('/bimbel-materi/admin/courses/'.$course->id.'/modules/'.$module->id.'/materials')
        ->assertOk()
        ->getContent();

    $snapshot = null;

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        $data = json_decode($json, true);

        if (str_contains((string) ($data['memo']['name'] ?? ''), 'materials-relation-manager')) {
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
