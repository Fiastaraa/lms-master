<?php

namespace App\Billing;

use App\Models\Tenant;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

final class TenantBillingContact
{
    public function email(Tenant $tenant): ?string
    {
        try {
            $email = $tenant->primaryAdmin()?->email;
        } catch (RoleDoesNotExist) {
            return null;
        }

        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return $email;
    }
}
