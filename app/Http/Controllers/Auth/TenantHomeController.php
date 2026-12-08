<?php

namespace App\Http\Controllers\Auth;

use App\Authorization\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantHomeController extends Controller
{
    public function show(Request $request, Tenant $tenant): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $role = $user->getRoleNames()
            ->map(fn (string $name) => RoleName::tryFrom($name)?->label() ?? $name)
            ->implode(', ');

        return view('tenant.home', [
            'tenant' => $tenant,
            'user' => $user,
            'roleLabel' => $role !== '' ? $role : 'Belum ada role',
        ]);
    }
}
