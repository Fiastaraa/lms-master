<?php

namespace App\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginAttempt
{
    /**
     * Hash bcrypt tetap supaya akun yang tidak ada tetap memakan waktu yang sama.
     */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(
        private UserFinder $users,
        private LoginRateLimiter $limiter,
        private TenantAccess $access,
    ) {}

    public function check(string $identifier, string $password, ?Tenant $tenant, string $ip): LoginResult
    {
        $identifier = Username::normalizeLogin($identifier);
        $key = $this->limiter->key($tenant?->id, $identifier, $ip);

        if ($this->limiter->tooManyAttempts($key)) {
            return LoginResult::failed($this->limiter->message($key));
        }

        $user = $this->users->byLogin($identifier, $tenant);
        $passwordHash = $user?->password ?? self::DUMMY_HASH;
        $passwordMatches = Hash::check($password, $passwordHash);

        if ($user === null || ! $passwordMatches) {
            $this->limiter->hit($key);

            return LoginResult::failed(LoginMessages::INVALID);
        }

        $reason = $this->access->denialReasonFor($user);

        if ($reason !== null) {
            $this->limiter->hit($key);

            return LoginResult::failed($reason);
        }

        return LoginResult::success($user);
    }

    public function establish(User $user, bool $remember, ?Tenant $tenant, string $identifier, string $ip): void
    {
        $this->limiter->clear($this->limiter->key(
            $tenant?->id,
            Username::normalizeLogin($identifier),
            $ip,
        ));

        $guard = $tenant === null ? PanelSession::SUPER_GUARD : PanelSession::TENANT_GUARD;

        Auth::guard($guard)->login($user, $remember);
        Auth::shouldUse($guard);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        setPermissionsTeamId(PermissionTeam::idFor($user));

        $user->forceFill(['last_login_at' => now()])->save();
    }
}
