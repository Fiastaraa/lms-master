<?php

use App\Models\Tenant;
use App\Support\TenantContext;

if (! function_exists('currentTenant')) {
    /**
     * Tenant aktif pada request/job saat ini, atau null di panel platform dan CLI.
     */
    function currentTenant(): ?Tenant
    {
        return TenantContext::get();
    }
}
