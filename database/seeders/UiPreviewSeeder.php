<?php

namespace Database\Seeders;

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Learning\CourseProgress;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quizzes\QuizBuilder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Data demo untuk melihat tampilan dashboard & halaman siswa secara lokal.
 * Semua akun memakai kata sandi: password
 */
class UiPreviewSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'password';

    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);

        $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->first();
        if (! $tenant instanceof Tenant) {
            $this->command?->warn('Tenant bimbel-ktn belum ada. Jalankan php artisan db:seed terlebih dulu.');

            return;
        }

        $this->upsertStaff($tenant, RoleName::AdminTenant, 'preview-admin@bimbel-ktn.test', 'Admin Demo KTN');
        $this->upsertStaff($tenant, RoleName::Kurikulum, 'preview-kurikulum@bimbel-ktn.test', 'Kurikulum Demo');
        $guru = $this->upsertStaff($tenant, RoleName::Guru, 'preview-guru@bimbel-ktn.test', 'Guru Demo');
        $mentor = $this->upsertStaff($tenant, RoleName::Mentor, 'preview-mentor@bimbel-ktn.test', 'Mentor Demo');
        $siswa = $this->upsertStudent($tenant, 'demo.siswa', 'Siswa Demo');
        $students = [$siswa];

        for ($i = 1; $i <= 19; $i++) {
            $students[] = $this->upsertStudent($tenant, sprintf('siswa_%02d', $i), 'Siswa '.$i);
        }

        MentorAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->id,
            'mentor_id' => $mentor->id,
            'student_id' => $siswa->id,
        ]);

        $course = Course::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'slug' => 'matematika-demo',
            ],
            [
                'title' => 'Matematika Dasar',
                'description' => 'Kursus contoh untuk pratinjau dashboard siswa: modul, progres, dan nilai kuis.',
                'status' => CourseStatus::Published,
            ],
        );

        CourseTeacher::query()->firstOrCreate([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'user_id' => $guru->id,
        ]);

        foreach ($students as $student) {
            Enrollment::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'course_id' => $course->id,
                    'student_id' => $student->id,
                ],
                ['status' => EnrollmentStatus::Active],
            );
        }

        $module = Module::query()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'course_id' => $course->id,
                'title' => 'Bilangan & Operasi',
            ],
        );

        $material = Material::query()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'module_id' => $module->id,
                'title' => 'Penjumlahan Cepat',
            ],
            [
                'type' => MaterialType::Text,
                'body' => '<p>Materi contoh untuk menghitung progres belajar.</p>',
            ],
        );

        $quiz = $module->quizzes()->where('title', 'Kuis Bilangan')->first();
        if ($quiz === null) {
            $quiz = QuizBuilder::create($module, [
                'title' => 'Kuis Bilangan',
                'pass_score' => 70,
                'questions' => [
                    [
                        'body' => 'Berapa 7 + 5?',
                        'options' => [
                            ['body' => '12', 'is_correct' => true],
                            ['body' => '11', 'is_correct' => false],
                        ],
                    ],
                ],
            ]);
        }

        app(CourseProgress::class)->markMaterialCompleted($siswa, $material);

        QuizAttempt::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'quiz_id' => $quiz->id,
                'student_id' => $siswa->id,
            ],
            [
                'score' => 100,
                'passed' => true,
                'submitted_at' => now(),
            ],
        );

        $tenant->update([
            'primary_color' => '#1D4ED8',
            'secondary_color' => '#0EA5E9',
        ]);

        $this->command?->info('Akun demo (kata sandi: '.self::DEMO_PASSWORD.')');
        $this->command?->table(
            ['Peran', 'Login', 'URL setelah masuk'],
            [
                ['Siswa', 'demo.siswa', url('/bimbel-ktn')],
                ['Kurikulum', 'preview-kurikulum@bimbel-ktn.test', url('/bimbel-ktn/admin')],
                ['Guru', 'preview-guru@bimbel-ktn.test', url('/bimbel-ktn/admin')],
                ['Mentor', 'preview-mentor@bimbel-ktn.test', url('/bimbel-ktn/admin')],
                ['Admin tenant', 'preview-admin@bimbel-ktn.test', url('/bimbel-ktn/admin')],
                ['Super admin', 'admin@lms-master.test', url('/super')],
            ],
        );
    }

    private function upsertStaff(Tenant $tenant, RoleName $role, string $email, string $name): User
    {
        $user = User::query()->firstOrNew([
            'tenant_id' => $tenant->id,
            'email' => $email,
        ]);

        $user->fill([
            'name' => $name,
            'username' => null,
            'password' => Hash::make(self::DEMO_PASSWORD),
            'is_active' => true,
        ]);
        $user->save();

        $user->syncRoles([]);
        $user->assignTenantRole($role);

        return $user->fresh() ?? $user;
    }

    private function upsertStudent(Tenant $tenant, string $username, string $name): User
    {
        $user = User::query()->firstOrNew([
            'tenant_id' => $tenant->id,
            'username' => $username,
        ]);

        $user->fill([
            'name' => $name,
            'email' => null,
            'password' => Hash::make(self::DEMO_PASSWORD),
            'is_active' => true,
        ]);
        $user->save();

        $user->syncRoles([]);
        $user->assignTenantRole(RoleName::Siswa);

        return $user->fresh() ?? $user;
    }
}
