<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');
        $user = $request->user();

        if (! $tenant instanceof Tenant || ! $user instanceof User) {
            abort(403);
        }

        if ((int) $user->tenant_id !== (int) $tenant->id) {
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

        return $next($request);
    }
}
