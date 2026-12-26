<?php

namespace App\Http\Middleware;

use App\Auth\PanelSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantAccess;
use Closure;
use Illuminate\Http\Request;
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
            app(PanelSession::class)->logout($request, PanelSession::TENANT_GUARD);

            return redirect()
                ->route('tenant.login', $tenant)
                ->withErrors(['login' => $reason]);
        }

        return $next($request);
    }
}
