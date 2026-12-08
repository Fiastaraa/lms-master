<?php

namespace App\Users;

use App\Authorization\RoleName;
use App\Courses\CourseEnrollment;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;
use App\Tenancy\TenantQuery;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Impor siswa berjalan di request admin, tanpa antrian.
 * Seratus baris muat di batas waktu shared hosting. Baris gagal tidak disimpan.
 * Kata sandi dikembalikan ke pemanggil; email tidak dikirim.
 */
class StudentCsvImporter
{
    public function __construct(
        private TenantUserManager $users,
        private CourseEnrollment $enrollments,
    ) {}

    public function import(User $actor, Tenant $tenant, string $contents): StudentImportReport
    {
        $parsed = $this->parse($contents);
        $courses = $this->courses($tenant, $parsed);
        $rows = [];
        $seenUsernames = [];
        $seenEmails = [];

        foreach ($parsed as $row) {
            $username = $row['username'];
            $failure = $this->invalid($tenant, $row, $seenUsernames, $seenEmails, $courses);

            if ($failure !== null) {
                $rows[] = new StudentImportRow($row['line'], $username, false, $failure, null);

                continue;
            }

            $seenUsernames[$username] = true;

            if ($row['email'] !== null) {
                $seenEmails[$row['email']] = true;
            }

            try {
                $rows[] = $this->store($actor, $tenant, $row, $courses);
            } catch (ValidationException $exception) {
                $rows[] = new StudentImportRow(
                    $row['line'],
                    $username,
                    false,
                    (string) collect($exception->errors())->flatten()->first(),
                    null,
                );
            }
        }

        return new StudentImportReport($rows);
    }

    /**
     * @param  array{line: int, username: string, name: string, email: string|null, course: string|null, password: string|null}  $row
     * @param  array<string, Course>  $courses
     */
    private function store(User $actor, Tenant $tenant, array $row, array $courses): StudentImportRow
    {
        $input = [
            'role' => RoleName::Siswa->value,
            'name' => $row['name'],
            'username' => $row['username'],
            'email' => $row['email'],
            'is_active' => true,
            'password_mode' => $row['password'] === null ? PasswordSetup::Generate->value : PasswordSetup::Set->value,
        ];

        if ($row['password'] !== null) {
            $input['password'] = $row['password'];
            $input['password_confirmation'] = $row['password'];
        }

        $provisioned = $this->users->create($actor, $tenant, $input);
        $plain = $row['password'] ?? $provisioned->plainPassword;
        $course = $row['course'] === null ? null : ($courses[$row['course']] ?? null);

        if ($course instanceof Course) {
            try {
                $this->enrollments->enroll($actor, $course, $provisioned->user);
            } catch (Throwable $exception) {
                $provisioned->user->delete();

                throw $exception instanceof ValidationException
                    ? $exception
                    : ValidationException::withMessages([
                        'course' => 'Siswa tidak didaftarkan. Baris ini tidak disimpan.',
                    ]);
            }
        }

        $message = $course instanceof Course
            ? 'Siswa disimpan dan didaftarkan ke '.$course->title.'.'
            : 'Siswa disimpan.';

        return new StudentImportRow($row['line'], $row['username'], true, $message, $plain);
    }

    /**
     * @param  list<array{line: int, username: string, name: string, email: string|null, course: string|null, password: string|null}>  $rows
     * @param  array<string, true>  $seenUsernames
     * @param  array<string, true>  $seenEmails
     * @param  array<string, Course>  $courses
     */
    private function invalid(Tenant $tenant, array $row, array $seenUsernames, array $seenEmails, array $courses): ?string
    {
        if ($row['username'] === '') {
            return 'Username wajib diisi.';
        }

        if (! Username::isValid($row['username'])) {
            return Username::MESSAGE;
        }

        if ($row['name'] === '') {
            return 'Nama wajib diisi.';
        }

        if (mb_strlen($row['name']) > 255) {
            return 'Nama terlalu panjang.';
        }

        if (isset($seenUsernames[$row['username']])) {
            return 'Username ini sudah muncul di berkas.';
        }

        if ($this->usernameTaken($tenant, $row['username'])) {
            return 'Username ini sudah dipakai di bimbel ini.';
        }

        if ($row['email'] !== null) {
            if (filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
                return 'Email tidak valid.';
            }

            if (isset($seenEmails[$row['email']]) || $this->emailTaken($tenant, $row['email'])) {
                return 'Email ini sudah dipakai di bimbel ini.';
            }
        }

        if ($row['password'] !== null && strlen($row['password']) < 8) {
            return 'Kata sandi minimal 8 karakter.';
        }

        if ($row['course'] !== null && ! isset($courses[$row['course']])) {
            return 'Kursus "'.$row['course'].'" tidak ditemukan di bimbel ini.';
        }

        return null;
    }

    private function usernameTaken(Tenant $tenant, string $username): bool
    {
        return TenantQuery::forTenant(User::class, $tenant->id)
            ->where('username', $username)
            ->exists();
    }

    private function emailTaken(Tenant $tenant, string $email): bool
    {
        return TenantQuery::forTenant(User::class, $tenant->id)
            ->where('email', $email)
            ->exists();
    }

    /**
     * @param  list<array{line: int, username: string, name: string, email: string|null, course: string|null, password: string|null}>  $rows
     * @return array<string, Course>
     */
    private function courses(Tenant $tenant, array $rows): array
    {
        $slugs = [];

        foreach ($rows as $row) {
            if ($row['course'] !== null) {
                $slugs[$row['course']] = $row['course'];
            }
        }

        if ($slugs === []) {
            return [];
        }

        return TenantQuery::forTenant(Course::class, $tenant->id)
            ->whereIn('slug', array_values($slugs))
            ->get()
            ->keyBy(fn (Course $course): string => $course->slug)
            ->all();
    }

    /**
     * @return list<array{line: int, username: string, name: string, email: string|null, course: string|null, password: string|null}>
     */
    private function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $contents = str_replace("\r\n", "\n", $contents);
        $contents = str_replace("\r", "\n", $contents);

        if (trim($contents) === '') {
            throw ValidationException::withMessages([
                'file' => 'Berkas CSV harus punya kolom username dan name.',
            ]);
        }

        $firstLine = strtok($contents, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => 'Berkas tidak bisa dibaca.',
            ]);
        }

        fwrite($stream, $contents);
        rewind($stream);

        $header = fgetcsv($stream, 0, $delimiter);
        $map = $this->headerMap(is_array($header) ? $header : null);

        $rows = [];
        $line = 1;

        while (($data = fgetcsv($stream, 0, $delimiter)) !== false) {
            $line++;

            if ($this->blankRow($data)) {
                continue;
            }

            $rows[] = [
                'line' => $line,
                'username' => $this->cell($data, $map, 'username', lower: true),
                'name' => $this->cell($data, $map, 'name', lower: false),
                'email' => $this->optional($data, $map, 'email', lower: true),
                'course' => $this->optional($data, $map, 'course', lower: true),
                'password' => $this->optional($data, $map, 'password', lower: false),
            ];
        }

        fclose($stream);

        return $rows;
    }

    /**
     * @param  list<string|null>|null  $header
     * @return array<string, int>
     */
    private function headerMap(?array $header): array
    {
        $map = [];

        foreach ($header ?? [] as $index => $column) {
            $name = strtolower(trim((string) $column));

            if (in_array($name, ['username', 'name', 'email', 'course', 'password'], true)) {
                $map[$name] = $index;
            }
        }

        if (! isset($map['username'], $map['name'])) {
            throw ValidationException::withMessages([
                'file' => 'Berkas CSV harus punya kolom username dan name.',
            ]);
        }

        return $map;
    }

    /**
     * @param  list<string|null>  $data
     */
    private function blankRow(array $data): bool
    {
        foreach ($data as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string|null>  $data
     * @param  array<string, int>  $map
     */
    private function cell(array $data, array $map, string $column, bool $lower): string
    {
        $value = trim((string) ($data[$map[$column]] ?? ''));

        return $lower ? mb_strtolower($value) : $value;
    }

    /**
     * @param  list<string|null>  $data
     * @param  array<string, int>  $map
     */
    private function optional(array $data, array $map, string $column, bool $lower): ?string
    {
        if (! isset($map[$column])) {
            return null;
        }

        $value = $this->cell($data, $map, $column, $lower);

        return $value === '' ? null : $value;
    }
}
