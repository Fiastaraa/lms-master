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

        abort_unless($user->roleName() === RoleName::Siswa, 403, 'Halaman ini khusus untuk siswa.');

        return view('tenant.home', [
            'tenant' => $tenant,
            'user' => $user,
            'roleLabel' => RoleName::Siswa->label(),
        ]);
    }
}
