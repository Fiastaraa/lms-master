<?php

namespace App\Http\Controllers;

use App\Auth\PermissionTeam;
use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Galeri pratinjau UI — hanya tersedia di lingkungan local.
 */
class PreviewGalleryController extends Controller
{
    public function index(): View
    {
        $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->first();

        return view('preview.tampilan', [
            'tenant' => $tenant,
        ]);
    }

    public function demoLogin(Request $request): RedirectResponse
    {
        $role = (string) $request->string('role');

        $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->firstOrFail();

        $user = match ($role) {
            'siswa' => User::query()
                ->where('tenant_id', $tenant->id)
                ->where('username', 'demo.siswa')
                ->first(),
            'kurikulum' => User::query()->where('tenant_id', $tenant->id)->where('email', 'preview-kurikulum@bimbel-ktn.test')->first(),
            'guru' => User::query()->where('tenant_id', $tenant->id)->where('email', 'preview-guru@bimbel-ktn.test')->first(),
            'mentor' => User::query()->where('tenant_id', $tenant->id)->where('email', 'preview-mentor@bimbel-ktn.test')->first(),
            'admin' => User::query()->where('tenant_id', $tenant->id)->where('email', 'preview-admin@bimbel-ktn.test')->first(),
            'super' => User::query()->whereNull('tenant_id')->where('email', config('lms.super_admin.email'))->first(),
            default => null,
        };

        if (! $user instanceof User) {
            return redirect()
                ->route('preview.tampilan')
                ->with('preview_error', 'Akun demo belum ada. Jalankan: php artisan db:seed --class=UiPreviewSeeder');
        }

        $guard = $role === 'super' ? 'super' : 'web';
        auth()->guard($guard)->login($user);
        auth()->shouldUse($guard);
        setPermissionsTeamId(PermissionTeam::idFor($user));

        if ($role === 'siswa') {
            return redirect()->route('tenant.home', $tenant);
        }

        if ($role === 'super') {
            return redirect('/super');
        }

        if ($user->roleName() === RoleName::Siswa) {
            return redirect()->route('tenant.home', $tenant);
        }

        return redirect('/'.$tenant->slug.'/admin');
    }
}
