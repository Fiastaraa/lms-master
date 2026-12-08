<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');

        if (is_string($tenant)) {
            $tenant = Tenant::query()->where('slug', $tenant)->first();
        }

        if (! $tenant instanceof Tenant) {
            abort(404);
        }

        $request->route()?->setParameter('tenant', $tenant);
        TenantContext::set($tenant);

        try {
            return $next($request);
        } finally {
            TenantContext::forget();
        }
    }
}
