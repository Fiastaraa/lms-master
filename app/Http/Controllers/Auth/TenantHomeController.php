<?php

namespace App\Http\Controllers\Auth;

use App\Authorization\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantHomeController extends Controller
{
    public function show(Request $request, Tenant $tenant): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $destination = app(TenantDestination::class);

        if ($destination->opensStaffPanel($user)) {
            return redirect()->to($destination->panelUrl($tenant));
        }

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
