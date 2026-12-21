<?php

use App\Authorization\RoleName;
use App\Enums\MaterialType;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Material;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantQuery;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function courseMember(Tenant $tenant, RoleName $role): User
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

it('creates related course rows and keeps slugs unique inside a tenant', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $author = courseMember($tenant, RoleName::Kurikulum);
    $guru = courseMember($tenant, RoleName::Guru);

    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika Dasar',
        'created_by' => $author->id,
    ]);
    $sameTitle = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika Dasar',
        'created_by' => $author->id,
    ]);
    $elsewhere = Course::factory()->forTenant($other)->create([
        'title' => 'Matematika Dasar',
    ]);

    expect($course->slug)->toBe('matematika-dasar')
        ->and($sameTitle->slug)->toBe('matematika-dasar-2')
        ->and($elsewhere->slug)->toBe('matematika-dasar')
        ->and($course->creator->is($author))->toBeTrue();

    $course->update(['title' => 'Judul Baru']);

    expect($course->fresh()->slug)->toBe('matematika-dasar');

    $assignment = CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);

    $first = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Bilangan',
    ]);
    $second = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Aljabar',
    ]);
    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $first->id,
        'type' => MaterialType::Text,
        'title' => 'Catatan',
        'body' => 'Halo',
    ]);

    expect($first->position)->toBe(1)
        ->and($second->position)->toBe(2)
        ->and($material->position)->toBe(1)
        ->and($course->teachers()->pluck('users.id')->all())->toBe([$guru->id])
        ->and($course->modules()->pluck('title')->all())->toBe(['Bilangan', 'Aljabar'])
        ->and($first->materials()->pluck('title')->all())->toBe(['Catatan'])
        ->and($material->module->is($first))->toBeTrue()
        ->and($assignment->teacher->is($guru))->toBeTrue();
});

it('stores every material type', function () {
    $tenant = Tenant::factory()->create();

    foreach (MaterialType::cases() as $type) {
        $material = Material::factory()->forTenant($tenant)->create([
            'type' => $type,
            'title' => $type->value,
        ]);

        expect($material->fresh()->type)->toBe($type);
    }

    expect(Material::factory()->forTenant($tenant)->youtube()->create()->youtube_video_id)->toBe('dQw4w9WgXcQ')
        ->and(Material::factory()->forTenant($tenant)->pdf()->create()->type)->toBe(MaterialType::Pdf);
});

it('rejects a teacher or a child row from another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $courseA = Course::factory()->forTenant($tenantA)->create();
    $courseB = Course::factory()->forTenant($tenantB)->create();
    $guruA = courseMember($tenantA, RoleName::Guru);
    $guruB = courseMember($tenantB, RoleName::Guru);
    $siswaA = courseMember($tenantA, RoleName::Siswa);
    $moduleA = Module::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'title' => 'Bab',
    ]);

    expect(fn () => CourseTeacher::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'user_id' => $guruB->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => CourseTeacher::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseB->id,
        'user_id' => $guruA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => CourseTeacher::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'user_id' => $siswaA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => Module::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseB->id,
        'title' => 'Siluman',
    ]))->toThrow(ValidationException::class);

    expect(fn () => Material::query()->create([
        'tenant_id' => $tenantA->id,
        'module_id' => Module::factory()->forTenant($tenantB)->create()->id,
        'type' => MaterialType::Text,
        'title' => 'Siluman',
        'body' => 'Tidak',
    ]))->toThrow(ValidationException::class);

    DB::table('course_teacher')->insert([
        'tenant_id' => $tenantB->id,
        'course_id' => $courseA->id,
        'user_id' => $guruB->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($courseA->teachers()->pluck('users.id')->all())->toBe([])
        ->and($moduleA->course->is($courseA))->toBeTrue();
});

it('deletes child rows when a module or course is removed', function () {
    $tenant = Tenant::factory()->create();
    $course = Course::factory()->forTenant($tenant)->create();
    $guru = courseMember($tenant, RoleName::Guru);
    CourseTeacher::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'user_id' => $guru->id,
    ]);
    $kept = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Tetap',
    ]);
    $removed = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Hapus',
    ]);
    $material = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $removed->id,
        'type' => MaterialType::Text,
        'title' => 'Catatan',
        'body' => 'Halo',
    ]);
    $rawModule = Module::query()->create([
        'tenant_id' => $tenant->id,
        'course_id' => $course->id,
        'title' => 'Lewat database',
    ]);
    $rawMaterial = Material::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $rawModule->id,
        'type' => MaterialType::Pdf,
        'title' => 'Berkas',
    ]);

    $removed->delete();

    expect(TenantQuery::findAny(Module::class, $removed->id))->toBeNull()
        ->and(TenantQuery::findAny(Material::class, $material->id))->toBeNull()
        ->and(TenantQuery::findAny(Module::class, $kept->id))->not->toBeNull();

    DB::table('modules')->where('id', $rawModule->id)->delete();

    expect(DB::table('materials')->where('id', $rawMaterial->id)->exists())->toBeFalse();

    $course->delete();

    expect(TenantQuery::findAny(Course::class, $course->id))->toBeNull()
        ->and(TenantQuery::findAny(Module::class, $kept->id))->toBeNull()
        ->and(DB::table('course_teacher')->where('course_id', $course->id)->exists())->toBeFalse();
});

it('keeps a course cover inside the tenant folder and leaves other files alone', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $course = Course::factory()->forTenant($tenant)->create();
    $owned = CourseCover::directory($tenant).'/cover.png';
    $foreign = CourseCover::directory($other).'/rahasia.png';
    Storage::disk('public')->put($owned, 'mine');
    Storage::disk('public')->put($foreign, 'secret');

    $course->update(['cover_path' => $owned]);

    expect($course->fresh()->cover_path)->toBe($owned);

    expect(fn () => $course->fresh()->update(['cover_path' => $foreign]))->toThrow(ValidationException::class)
        ->and(fn () => $course->fresh()->update(['cover_path' => '../.env']))->toThrow(ValidationException::class)
        ->and($course->fresh()->cover_path)->toBe($owned);

    $course->fresh()->delete();

    Storage::disk('public')->assertMissing($owned);
    Storage::disk('public')->assertExists($foreign);

    $left = Course::factory()->forTenant($tenant)->create();
    $left->forceFill(['cover_path' => $foreign])->saveQuietly();
    $left->delete();

    Storage::disk('public')->assertExists($foreign);

    $directoryFile = CourseCover::directory($tenant).'/sisa.png';
    Storage::disk('public')->put($directoryFile, 'x');
    $tenant->delete();

    Storage::disk('public')->assertMissing($directoryFile);
    Storage::disk('public')->assertExists($foreign);
});

it('rolls the content migration back and forward', function () {
    expect(Schema::hasColumns('courses', [
        'tenant_id', 'title', 'slug', 'description', 'cover_path', 'status', 'created_by',
    ]))->toBeTrue()
        ->and(Schema::hasColumns('course_teacher', ['tenant_id', 'course_id', 'user_id']))->toBeTrue()
        ->and(Schema::hasColumns('modules', ['tenant_id', 'course_id', 'title', 'position']))->toBeTrue()
        ->and(Schema::hasColumns('materials', [
            'tenant_id', 'module_id', 'type', 'title', 'youtube_video_id', 'file_path', 'original_name', 'file_size', 'body', 'position',
        ]))->toBeTrue()
        ->and(Schema::getColumnType('courses', 'status'))->toBe('enum')
        ->and(Schema::getColumnType('materials', 'type'))->toBe('enum');

    expect(DB::table('migrations')->where('migration', '2026_12_08_150000_create_course_structure_tables')->exists())->toBeTrue()
        ->and(DB::table('migrations')->where('migration', '2026_12_08_160000_create_enrollments_table')->exists())->toBeTrue();

    DB::rollBack();

    $steps = 0;

    while (Schema::hasTable('courses') && $steps < 12) {
        $this->artisan('migrate:rollback', ['--step' => 1, '--force' => true])->assertSuccessful();
        $steps++;
    }

    expect($steps)->toBeGreaterThan(0)
        ->and(Schema::hasTable('courses'))->toBeFalse()
        ->and(Schema::hasTable('course_teacher'))->toBeFalse()
        ->and(Schema::hasTable('modules'))->toBeFalse()
        ->and(Schema::hasTable('materials'))->toBeFalse()
        ->and(Schema::hasTable('enrollments'))->toBeFalse();

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    expect(Schema::hasTable('courses'))->toBeTrue()
        ->and(Schema::hasTable('course_teacher'))->toBeTrue()
        ->and(Schema::hasTable('modules'))->toBeTrue()
        ->and(Schema::hasTable('materials'))->toBeTrue()
        ->and(Schema::hasTable('enrollments'))->toBeTrue();

    DB::beginTransaction();
});
