<?php

namespace App\Support;

use App\Auth\LoginMessages;
use App\Billing\SubscriptionNotice;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;

/**
 * Titik cek akses tenant saat login.
 *
 * subscription_ends_at sendiri tidak memblokir. Yang memblokir: status
 * nonaktif, atau grace_ends_at yang sudah lewat hari ini. FreePass hanya
 * melewati pemblokiran tanggal, bukan status nonaktif. Hari pada
 * grace_ends_at masih boleh masuk. Pengisian grace dan pengingat ada di
 * siklus langganan harian.
 */
class TenantAccess
{
    public function blockReason(Tenant $tenant): ?string
    {
        if ($tenant->status === TenantStatus::Inactive) {
            return LoginMessages::INACTIVE_TENANT;
        }

        if (app(SubscriptionNotice::class)->isBlocked($tenant)) {
            return LoginMessages::GRACE_EXPIRED;
        }

        return null;
    }

    public function denialReasonFor(User $user): ?string
    {
        if (! $user->is_active) {
            return $user->tenant_id === null
                ? LoginMessages::INACTIVE_PLATFORM_USER
                : LoginMessages::INACTIVE_USER;
        }

        $tenant = $user->tenant;

        if ($tenant === null) {
            return null;
        }

        return $this->blockReason($tenant);
    }
}
