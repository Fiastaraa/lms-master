<?php

namespace App\Http\Controllers\Auth;

use App\Auth\LoginAttempt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TenantLoginRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PostLoginRedirect;
use App\Support\TenantAccess;
use App\Support\TenantDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TenantLoginController extends Controller
{
    public function create(Request $request, Tenant $tenant): View|RedirectResponse
    {
        $user = $request->user();

        if (
            $user instanceof User
            && (int) $user->tenant_id === (int) $tenant->id
            && app(TenantAccess::class)->denialReasonFor($user) === null
        ) {
            return redirect()->to(app(TenantDestination::class)->urlFor($user, $tenant));
        }

        return view('tenant.login', [
            'tenant' => $tenant,
            'blockMessage' => app(TenantAccess::class)->blockReason($tenant),
        ]);
    }

    public function store(TenantLoginRequest $request, Tenant $tenant, LoginAttempt $attempt): RedirectResponse
    {
        $identifier = $request->string('login')->toString();
        $ip = $request->ip() ?? '0.0.0.0';
        $result = $attempt->check(
            $identifier,
            $request->string('password')->toString(),
            $tenant,
            $ip,
        );

        if (! $result->successful() || $result->user === null) {
            return back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => $result->message]);
        }

        $attempt->establish(
            $result->user,
            $request->boolean('remember'),
            $tenant,
            $identifier,
            $ip,
        );

        return redirect()->to(app(PostLoginRedirect::class)->urlAfterTenantLogin($result->user, $tenant));
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.login', $tenant);
    }
}
