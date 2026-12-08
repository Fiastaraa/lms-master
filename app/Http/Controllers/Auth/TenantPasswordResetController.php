<?php

namespace App\Http\Controllers\Auth;

use App\Auth\LoginMessages;
use App\Auth\PasswordResetter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantPasswordResetController extends Controller
{
    public function create(Tenant $tenant): View
    {
        return view('tenant.forgot-password', [
            'tenant' => $tenant,
        ]);
    }

    public function store(ForgotPasswordRequest $request, Tenant $tenant, PasswordResetter $resetter): RedirectResponse
    {
        $result = $resetter->request($request->string('login')->toString(), $tenant);

        if (! $result->successful) {
            return back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => $result->message]);
        }

        return back()->with('status', $result->message);
    }

    public function edit(Request $request, Tenant $tenant, string $token): View
    {
        return view('tenant.reset-password', [
            'tenant' => $tenant,
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function update(ResetPasswordRequest $request, Tenant $tenant, PasswordResetter $resetter): RedirectResponse
    {
        $reset = $resetter->reset(
            $tenant,
            $request->string('email')->toString(),
            $request->string('token')->toString(),
            $request->string('password')->toString(),
        );

        if (! $reset) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => LoginMessages::RESET_INVALID]);
        }

        return redirect()
            ->route('tenant.login', $tenant)
            ->with('status', LoginMessages::RESET_OK);
    }
}
