<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantAccess;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * User hanya boleh membuka panel tenant miliknya.
 * Tenant lain 403. Tenant/user yang diblokir dikembalikan ke login dengan pesan yang sama seperti #3.
 */
class EnsureFilamentTenantAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');

        if (is_string($tenant)) {
            $tenant = Tenant::query()->where('slug', $tenant)->first();
        }

        if (! $tenant instanceof Tenant) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user instanceof User || (int) $user->tenant_id !== (int) $tenant->id) {
            abort(403, 'Akun ini tidak terdaftar di tenant tersebut.');
        }

        $reason = app(TenantAccess::class)->denialReasonFor($user);

        if ($reason !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('tenant.login', $tenant)
                ->withErrors(['login' => $reason]);
        }

        TenantContext::set($tenant);

        try {
            return $next($request);
        } finally {
            TenantContext::forget();
        }
    }
}
