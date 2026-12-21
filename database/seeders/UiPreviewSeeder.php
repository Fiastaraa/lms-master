<?php

namespace Database\Seeders;

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialType;
use App\Learning\CourseProgress;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Option;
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

        $this->upsertStaff($tenant, RoleName::AdminTenant, 'preview-admin@bimbel-ktn.test', 'Rina Kartika');
        $this->upsertStaff($tenant, RoleName::Kurikulum, 'preview-kurikulum@bimbel-ktn.test', 'Dimas Pratama');
        $guru = $this->upsertStaff($tenant, RoleName::Guru, 'preview-guru@bimbel-ktn.test', 'Sari Wulandari');
        $mentor = $this->upsertStaff($tenant, RoleName::Mentor, 'preview-mentor@bimbel-ktn.test', 'Andi Nugroho');
        $siswa = $this->upsertStudent($tenant, 'demo.siswa', 'Bima Santoso');
        $students = [$siswa];
        $names = $this->studentNames();

        for ($i = 1; $i <= 19; $i++) {
            $students[] = $this->upsertStudent($tenant, sprintf('siswa_%02d', $i), $names[$i - 1]);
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
                'description' => 'Bilangan bulat untuk kelas 4–6. Kita latih menjumlahkan dengan memecah angka ke puluhan.',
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

        $material = Material::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'module_id' => $module->id,
                'title' => 'Penjumlahan Cepat',
            ],
            [
                'type' => MaterialType::Text,
                'body' => '<p>Kalau dua angka dijumlahkan, pecah salah satunya supaya mudah mencapai puluhan.</p><p>Contoh: 7 + 5. Lima dipecah menjadi 3 dan 2, karena 7 + 3 = 10. Sisanya 2, jadi 10 + 2 = 12.</p><p>Coba 8 + 6. Delapan butuh 2 untuk menjadi 10, sisa 4. Hasilnya 14.</p>',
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

        $attempt = QuizAttempt::query()->updateOrCreate(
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

        $question = $quiz->questions()->with('options')->first();
        $correct = $question?->options->first(fn (Option $option): bool => (bool) $option->is_correct);

        if ($question !== null && $correct instanceof Option) {
            AttemptAnswer::query()->updateOrCreate(
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'tenant_id' => $tenant->id,
                    'option_id' => $correct->id,
                    'is_correct' => true,
                ],
            );
        }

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

    /**
     * @return list<string>
     */
    private function studentNames(): array
    {
        return [
            'Ayu Lestari',
            'Bagus Wirawan',
            'Citra Maharani',
            'Dewi Anggraini',
            'Eka Prasetyo',
            'Farah Nadia',
            'Galih Saputra',
            'Hana Putri',
            'Indra Kurniawan',
            'Jihan Aulia',
            'Krisna Wijaya',
            'Laras Safitri',
            'Mario Aditya',
            'Nisa Rahmawati',
            'Omar Fadhil',
            'Putri Anindya',
            'Raka Firmansyah',
            'Salsa Amelia',
            'Tegar Mahendra',
        ];
    }
}
