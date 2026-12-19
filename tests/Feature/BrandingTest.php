<?php

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Filament\App\Pages\Branding;
use App\Materials\StorageQuota;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\BrandPalette;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantLogo;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('lets tenant admin preview and update branding while falling back safely on low contrast colors', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create([
        'slug' => 'bimbel-alpha',
        'name' => 'Bimbel Alpha',
        'primary_color' => '#1D4ED8',
        'secondary_color' => '#0EA5E9',
    ]);

    actingAsTenantUser(RoleName::AdminTenant, $tenant);

    $this->get('/bimbel-alpha/admin/branding')
        ->assertOk()
        ->assertSee('Pratinjau Halaman Siswa')
        ->assertSee('Bimbel Alpha');

    Livewire::test(Branding::class)
        ->fillForm([
            'primary_color' => '#FEF08A',
            'secondary_color' => '#FFFFFF',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSee('Peringatan kontras rendah');

    $tenant->refresh();

    expect($tenant->primary_color)->toBe('#FEF08A')
        ->and($tenant->brandColor('primary'))->toBe(BrandPalette::DEFAULT_PRIMARY)
        ->and($tenant->brandColor('secondary'))->toBe(BrandPalette::DEFAULT_SECONDARY);

    // Student login page renders safe default CSS tokens instead of unreadable bright colors
    auth()->logout();

    $this->get(route('tenant.login', $tenant))
        ->assertOk()
        ->assertSee('--brand-primary: '.BrandPalette::DEFAULT_PRIMARY, false)
        ->assertSee('--color-primary: '.BrandPalette::DEFAULT_PRIMARY, false)
        ->assertSee('--brand-secondary: '.BrandPalette::DEFAULT_SECONDARY, false)
        ->assertSee('--color-secondary: '.BrandPalette::DEFAULT_SECONDARY, false);
});

it('renders isolated logos and css color variables for each tenant on student pages', function () {
    Storage::fake('public');

    $tenantA = Tenant::factory()->create([
        'slug' => 'bimbel-merah',
        'name' => 'Bimbel Merah',
        'primary_color' => '#B91C1C',
        'secondary_color' => '#EA580C',
    ]);

    $tenantB = Tenant::factory()->create([
        'slug' => 'bimbel-hijau',
        'name' => 'Bimbel Hijau',
        'primary_color' => '#047857',
        'secondary_color' => '#0D9488',
    ]);

    $logoA = TenantLogo::directory($tenantA).'/logo-a.png';
    $logoB = TenantLogo::directory($tenantB).'/logo-b.png';
    Storage::disk('public')->put($logoA, 'png-a');
    Storage::disk('public')->put($logoB, 'png-b');
    $tenantA->update(['logo_path' => $logoA]);
    $tenantB->update(['logo_path' => $logoB]);

    $studentA = actingAsTenantUser(RoleName::Siswa, $tenantA, ['username' => 'siswa_brand_a']);
    $courseA = Course::factory()->forTenant($tenantA)->create(['status' => CourseStatus::Published]);
    Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'student_id' => $studentA->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->get(route('tenant.home', $tenantA))
        ->assertOk()
        ->assertSee('Bimbel Merah')
        ->assertSee($logoA)
        ->assertSee('--color-primary: #B91C1C', false)
        ->assertSee('--color-secondary: #EA580C', false)
        ->assertDontSee($logoB)
        ->assertDontSee('#047857');

    $studentB = actingAsTenantUser(RoleName::Siswa, $tenantB, ['username' => 'siswa_brand_b']);

    $this->actingAs($studentB)
        ->get(route('tenant.home', $tenantB))
        ->assertOk()
        ->assertSee('Bimbel Hijau')
        ->assertSee($logoB)
        ->assertSee('--color-primary: #047857', false)
        ->assertSee('--color-secondary: #0D9488', false)
        ->assertDontSee($logoA)
        ->assertDontSee('#B91C1C');

    auth()->logout();

    $this->get(route('tenant.login', $tenantB))
        ->assertOk()
        ->assertSee('Bimbel Hijau')
        ->assertSee($logoB)
        ->assertSee('--color-primary: #047857', false)
        ->assertSee('--color-secondary: #0D9488', false);
});

it('counts a new logo toward storage quota and rejects one that would overflow it', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create();
    $tenant->plan->update(['storage_quota_mb' => 1]);

    $cover = CourseCover::directory($tenant).'/sampul.png';
    Storage::disk('public')->put($cover, str_repeat('a', 900 * 1024));
    $course = Course::factory()->forTenant($tenant)->create();
    $course->forceFill(['cover_path' => $cover])->saveQuietly();

    $tooBig = TenantLogo::directory($tenant).'/besar.png';
    Storage::disk('public')->put($tooBig, str_repeat('b', 200 * 1024));

    expect(fn () => $tenant->update(['logo_path' => $tooBig]))->toThrow(ValidationException::class)
        ->and($tenant->fresh()->logo_path)->toBeNull();

    $small = TenantLogo::directory($tenant).'/kecil.png';
    Storage::disk('public')->put($small, 'logo-kecil');
    $tenant->update(['logo_path' => $small]);

    expect($tenant->fresh()->logo_path)->toBe($small)
        ->and(app(StorageQuota::class)->usedBytes($tenant->fresh()))->toBeGreaterThan(900 * 1024);
});

it('stores the default brand colors when a tenant row omits them', function () {
    $plan = Plan::factory()->create();

    DB::table('tenants')->insert([
        'name' => 'Tanpa Warna',
        'slug' => 'tanpa-warna',
        'status' => 'active',
        'plan_id' => $plan->id,
        'is_freepass' => false,
        'online_class_addon' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('tenants')->where('slug', 'tanpa-warna')->first();

    expect($row->primary_color)->toBe('#1D4ED8')
        ->and($row->secondary_color)->toBe('#0EA5E9');
});
