<?php

namespace App\Auth;

use App\Models\Tenant;
use App\Support\TenantAccess;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetter
{
    public function __construct(
        private UserFinder $users,
        private TenantAccess $access,
    ) {}

    public function request(string $identifier, ?Tenant $tenant): PasswordResetResult
    {
        $user = $this->users->byLogin($identifier, $tenant);

        if ($user === null) {
            return PasswordResetResult::sent(LoginMessages::RESET_SENT);
        }

        $reason = $this->access->denialReasonFor($user);

        if ($reason !== null) {
            return PasswordResetResult::rejected($reason);
        }

        if ($user->email === null) {
            return PasswordResetResult::rejected(LoginMessages::NO_EMAIL);
        }

        if (Password::broker()->getRepository()->recentlyCreatedToken($user)) {
            return PasswordResetResult::sent(LoginMessages::RESET_SENT);
        }

        $token = Password::broker()->createToken($user);
        $user->sendPasswordResetNotification($token);

        return PasswordResetResult::sent(LoginMessages::RESET_SENT);
    }

    public function reset(?Tenant $tenant, string $email, string $token, string $password): bool
    {
        $user = $this->users->byEmail($email, $tenant);

        if ($user === null || $user->email === null) {
            return false;
        }

        if ($this->access->denialReasonFor($user) !== null) {
            return false;
        }

        if (! Password::broker()->tokenExists($user, $token)) {
            return false;
        }

        $user->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        Password::broker()->deleteToken($user);

        event(new PasswordReset($user));

        return true;
    }
}
