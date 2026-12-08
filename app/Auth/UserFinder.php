<?php

namespace App\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;
use App\Tenancy\TenantQuery;

class UserFinder
{
    public function byLogin(string $identifier, ?Tenant $tenant): ?User
    {
        $identifier = Username::normalizeLogin($identifier);

        if ($identifier === '') {
            return null;
        }

        $query = $tenant === null
            ? TenantQuery::forPlatform(User::class)
            : TenantQuery::forTenant(User::class, $tenant->id);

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

        $query = $tenant === null
            ? TenantQuery::forPlatform(User::class)
            : TenantQuery::forTenant(User::class, $tenant->id);

        return $query->where('email', $email)->first();
    }
}
