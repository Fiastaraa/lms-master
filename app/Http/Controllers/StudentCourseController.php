<?php

namespace App\Http\Controllers;

use App\Authorization\RoleName;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StudentCourseController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, Course $course): View
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
            && $user->roleName() === RoleName::Siswa
            && Gate::forUser($user)->allows('view', $course),
            403,
            'Kamu tidak memiliki akses ke kursus ini.'
        );

        return view('tenant.course', [
            'tenant' => $tenant,
            'user' => $user,
            'course' => $course,
            'roleLabel' => RoleName::Siswa->label(),
        ]);
    }
}
