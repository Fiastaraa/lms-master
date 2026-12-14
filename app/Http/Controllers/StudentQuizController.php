<?php

namespace App\Http\Controllers;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StudentQuizController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, Course $course, Quiz $quiz): View
    {
        $user = $request->user();

        $belongsToCourse = $quiz->module()
            ->where('tenant_id', $tenant->id)
            ->where('course_id', $course->id)
            ->exists();

        abort_unless($belongsToCourse, 404);

        abort_unless(
            $user instanceof User
            && $user->roleName() === RoleName::Siswa
            && Gate::forUser($user)->allows('view', $course)
            && Gate::forUser($user)->allows('view', $quiz),
            403,
            'Kamu tidak memiliki akses ke kuis ini.'
        );

        return view('tenant.quiz', [
            'tenant' => $tenant,
            'user' => $user,
            'course' => $course,
            'quiz' => $quiz,
            'roleLabel' => RoleName::Siswa->label(),
        ]);
    }
}
