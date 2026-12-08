<?php

namespace App\Courses;

use App\Enums\CourseStatus;
use App\Models\Course;

/**
 * Siswa hanya melihat kursus yang sudah terbit dan yang ia ikuti.
 * Argumen $enrolled disiapkan untuk tabel enrollment. Sampai tabel itu ada,
 * pemanggil mengirim false. Draf tetap tertutup walaupun siswa sudah terdaftar.
 */
final class CourseVisibility
{
    public static function studentCanView(Course $course, bool $enrolled): bool
    {
        return $course->status === CourseStatus::Published && $enrolled;
    }
}
