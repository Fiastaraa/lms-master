<?php

use App\Authorization\RoleName;
use App\Filament\App\Pages\ImportStudents;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use App\Users\StudentCsvImporter;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('imports rows without email, rejects rows without username, and reports each failure', function () {
    Notification::fake();

    $tenant = Tenant::factory()->create();
    $admin = courseMember($tenant, RoleName::AdminTenant);
    $course = Course::factory()->forTenant($tenant)->create([
        'title' => 'Matematika',
        'slug' => 'matematika',
    ]);

    $csv = implode("\n", [
        'username,name,email,course,password',
        'budi.s,Budi Santoso,,matematika,rahasia-awal',
        ',Tanpa Username,anak@ktn.test,,',
        'siti.a,Siti Aminah,,,',
        'budi.s,Budi Lagi,,,',
        'andi.a,Andi,bukan-email,,,',
        'cita.a,Cita,,,pendek',
        'dodi.a,Dodi,,tidak-ada,',
    ]);

    $report = app(StudentCsvImporter::class)->import($admin, $tenant, $csv);

    expect($report->createdCount())->toBe(2)
        ->and($report->failedCount())->toBe(5);

    $byUser = collect($report->rows)->keyBy(fn ($row) => $row->line);

    expect($byUser[2]->created)->toBeTrue()
        ->and($byUser[2]->password)->toBe('rahasia-awal')
        ->and($byUser[2]->message)->toContain('Matematika')
        ->and($byUser[3]->created)->toBeFalse()
        ->and($byUser[3]->message)->toBe('Username wajib diisi.')
        ->and($byUser[4]->created)->toBeTrue()
        ->and($byUser[4]->password)->not->toBeNull()
        ->and(strlen((string) $byUser[4]->password))->toBeGreaterThanOrEqual(8)
        ->and($byUser[5]->message)->toBe('Username ini sudah muncul di berkas.')
        ->and($byUser[6]->message)->toBe('Email tidak valid.')
        ->and($byUser[7]->message)->toBe('Kata sandi minimal 8 karakter.')
        ->and($byUser[8]->message)->toContain('tidak-ada');

    $budi = User::query()->where('username', 'budi.s')->first();
    $siti = User::query()->where('username', 'siti.a')->first();

    expect($budi)->not->toBeNull()
        ->and($budi->email)->toBeNull()
        ->and($budi->roleName())->toBe(RoleName::Siswa)
        ->and($siti->email)->toBeNull()
        ->and(Enrollment::query()->where('student_id', $budi->id)->where('course_id', $course->id)->exists())->toBeTrue()
        ->and(Enrollment::query()->where('student_id', $siti->id)->exists())->toBeFalse()
        ->and(User::query()->where('username', 'andi.a')->exists())->toBeFalse()
        ->and(User::query()->where('username', 'dodi.a')->exists())->toBeFalse();

    Notification::assertNothingSent();
    Notification::assertNotSentTo($budi, SetPasswordNotification::class);
});

it('stops new active students at the plan limit and names the quota on the failed row', function () {
    $plan = Plan::factory()->create(['student_limit' => 2]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id, 'is_freepass' => false]);
    $admin = courseMember($tenant, RoleName::AdminTenant);
    courseMember($tenant, RoleName::Siswa);

    $csv = implode("\n", [
        'username,name,email',
        'satu.a,Satu,',
        'dua.a,Dua,dua@ktn.test',
        'tiga.a,Tiga,',
    ]);

    $report = app(StudentCsvImporter::class)->import($admin, $tenant, $csv);

    expect($report->createdCount())->toBe(1)
        ->and($report->rows[1]->created)->toBeFalse()
        ->and($report->rows[1]->message)->toContain('Kuota siswa aktif')
        ->and($report->rows[2]->message)->toContain('Kuota siswa aktif')
        ->and(User::query()->where('username', 'satu.a')->exists())->toBeTrue()
        ->and(User::query()->where('username', 'dua.a')->exists())->toBeFalse()
        ->and(User::query()->where('username', 'tiga.a')->exists())->toBeFalse();
});

it('imports one hundred students in under thirty seconds', function () {
    $tenant = Tenant::factory()->create();
    $admin = courseMember($tenant, RoleName::AdminTenant);
    $lines = ['username,name,email'];

    foreach (range(1, 100) as $number) {
        $lines[] = sprintf('siswa%03d,Siswa %03d,', $number, $number);
    }

    $started = microtime(true);
    $report = app(StudentCsvImporter::class)->import($admin, $tenant, implode("\n", $lines));
    $elapsed = microtime(true) - $started;

    expect($report->createdCount())->toBe(100)
        ->and($report->failedCount())->toBe(0)
        ->and($elapsed)->toBeLessThan(30)
        ->and(User::query()->where('username', 'siswa100')->exists())->toBeTrue();
});

it('shows the import result to the admin and keeps kurikulum out', function () {
    Notification::fake();
    Storage::fake('local');

    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    actingAsTenantUser(RoleName::Kurikulum, $tenant);

    $this->get('/bimbel-ktn/admin/import-students')->assertForbidden();

    actingAsTenantUser(RoleName::AdminTenant, $tenant);

    Livewire::test(ImportStudents::class)
        ->fillForm([
            'file' => UploadedFile::fake()->createWithContent(
                'siswa.csv',
                "username,name,email\nanak.s,Anak,\n",
                'text/csv',
            ),
        ])
        ->call('import')
        ->assertHasNoFormErrors()
        ->assertSee('anak.s')
        ->assertSee('Siswa disimpan.');

    expect(User::query()->where('username', 'anak.s')->first()?->email)->toBeNull();

    Notification::assertNothingSent();
});
