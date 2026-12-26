<?php

namespace App\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Logout satu panel tanpa menghapus sesi panel lain di browser yang sama.
 */
class PanelSession
{
    public const TENANT_GUARD = 'web';

    public const SUPER_GUARD = 'super';

    public function logout(Request $request, string $guard): void
    {
        Auth::guard($guard)->logout();

        if (! $request->hasSession()) {
            return;
        }

        $request->session()->forget('password_hash_'.$guard);

        if ($this->anotherGuardIsAuthenticated($guard)) {
            return;
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function tenantGuard(): string
    {
        return self::TENANT_GUARD;
    }

    public function superGuard(): string
    {
        return self::SUPER_GUARD;
    }

    private function anotherGuardIsAuthenticated(string $guard): bool
    {
        foreach ([self::TENANT_GUARD, self::SUPER_GUARD] as $candidate) {
            if ($candidate !== $guard && Auth::guard($candidate)->check()) {
                return true;
            }
        }

        return false;
    }
}
