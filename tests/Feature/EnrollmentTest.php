<?php

use App\Authorization\RoleName;
use App\Courses\CourseEnrollment;
use App\Enums\EnrollmentStatus;
use App\Filament\App\Resources\CourseResource\Pages\EditCourse;
use App\Filament\App\Resources\CourseResource\RelationManagers\EnrollmentsRelationManager;
use App\Filament\App\Resources\UserResource\Pages\ListUsers;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Tenant;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('rejects a cross-tenant pair and a second active enrollment', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $courseA = Course::factory()->forTenant($tenantA)->create(['title' => 'Matematika']);
    $courseB = Course::factory()->forTenant($tenantB)->create();
    $siswaA = courseMember($tenantA, RoleName::Siswa);
    $siswaB = courseMember($tenantB, RoleName::Siswa);
    $guruA = courseMember($tenantA, RoleName::Guru);
    $admin = courseMember($tenantA, RoleName::AdminTenant);

    $enrollment = app(CourseEnrollment::class)->enroll($admin, $courseA, $siswaA);

    expect($enrollment->isActive())->toBeTrue()
        ->and($enrollment->tenant_id)->toBe($tenantA->id);

    expect(fn () => app(CourseEnrollment::class)->enroll($admin, $courseA, $siswaA))
        ->toThrow(ValidationException::class);

    expect(fn () => Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'student_id' => $siswaA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseB->id,
        'student_id' => $siswaA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'student_id' => $siswaB->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => Enrollment::query()->create([
        'tenant_id' => $tenantA->id,
        'course_id' => $courseA->id,
        'student_id' => $guruA->id,
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(CourseEnrollment::class)->enroll($guruA, $courseA, $siswaA))
        ->toThrow(ValidationException::class);

    app(CourseEnrollment::class)->withdraw($admin, $enrollment);

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Withdrawn)
        ->and($siswaA->can('view', $courseA))->toBeFalse();

    $again = app(CourseEnrollment::class)->enroll($admin, $courseA, $siswaA);

    expect($again->is($enrollment))->toBeTrue()
        ->and($again->fresh()->isActive())->toBeTrue()
        ->and(Enrollment::query()->where('course_id', $courseA->id)->count())->toBe(1);

    $courseA->delete();

    expect(DB::table('enrollments')->where('course_id', $courseA->id)->exists())->toBeFalse();
});

it('lets an admin enroll and remove students from the course and the user list', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant);
    $kurikulum = courseMember($tenant, RoleName::Kurikulum);
    $siswa = courseMember($tenant, RoleName::Siswa);
    $kedua = courseMember($tenant, RoleName::Siswa);
    $course = Course::factory()->forTenant($tenant)->published()->create(['title' => 'Biologi']);
    $lain = Course::factory()->forTenant($tenant)->create(['title' => 'Kimia']);

    Livewire::test(EnrollmentsRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])
        ->callTableAction('enroll', data: [
            'student_ids' => [$siswa->id, $kedua->id],
        ])
        ->assertHasNoTableActionErrors();

    expect(Enrollment::query()->where('course_id', $course->id)->where('status', EnrollmentStatus::Active->value)->count())->toBe(2)
        ->and($siswa->can('view', $course))->toBeTrue();

    Livewire::test(EnrollmentsRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])
        ->callTableAction('enroll', data: [
            'student_ids' => [$siswa->id],
        ]);

    expect(Enrollment::query()->where('course_id', $course->id)->count())->toBe(2);

    $row = Enrollment::query()->where('course_id', $course->id)->where('student_id', $siswa->id)->first();

    Livewire::test(EnrollmentsRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])->callTableBulkAction('withdraw', [$row]);

    expect($row->fresh()->status)->toBe(EnrollmentStatus::Withdrawn)
        ->and($siswa->fresh()->can('view', $course))->toBeFalse();

    expect($kurikulum->can('view', $row))->toBeTrue()
        ->and($kurikulum->can('create', Enrollment::class))->toBeFalse()
        ->and($admin->can('delete', $row))->toBeTrue();

    actingAsTenantUser(RoleName::Kurikulum, $tenant);

    Livewire::test(EnrollmentsRelationManager::class, [
        'ownerRecord' => $course,
        'pageClass' => EditCourse::class,
    ])->assertTableActionHidden('enroll');

    actingAsTenantUser(RoleName::AdminTenant, $tenant);

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('enrollInCourses', [$kedua], data: [
            'course_ids' => [$lain->id],
        ]);

    expect(Enrollment::query()->where('course_id', $lain->id)->where('student_id', $kedua->id)->where('status', EnrollmentStatus::Active->value)->exists())->toBeTrue();

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('enrollInCourses', [$kedua], data: [
            'course_ids' => [$lain->id],
        ]);

    expect(Enrollment::query()->where('course_id', $lain->id)->count())->toBe(1);
});
