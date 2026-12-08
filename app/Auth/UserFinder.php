<?php

namespace App\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;

class UserFinder
{
    public function byLogin(string $identifier, ?Tenant $tenant): ?User
    {
        $identifier = Username::normalizeLogin($identifier);

        if ($identifier === '') {
            return null;
        }

        $query = User::query()->withoutGlobalScope('tenant');

        if ($tenant === null) {
            $query->whereNull('tenant_id');
        } else {
            $query->where('tenant_id', $tenant->id);
        }

        if (str_contains($identifier, '@')) {
            return $query->where('email', $identifier)->first();
        }

        return $query->where('username', $identifier)->first();
    }

    public function byEmail(string $email, ?Tenant $tenant): ?User
    {
        $email = Username::normalizeLogin($email);

        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }

        $query = User::query()->withoutGlobalScope('tenant')->where('email', $email);

        if ($tenant === null) {
            $query->whereNull('tenant_id');
        } else {
            $query->where('tenant_id', $tenant->id);
        }

        return $query->first();
    }
}
