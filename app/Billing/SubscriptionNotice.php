<?php

namespace App\Billing;

use App\Models\Tenant;

/**
 * Banner masa tenggang dan batas blokir penuh.
 *
 * Hari pada grace_ends_at masih masa tenggang. Blokir mulai hari berikutnya.
 * subscription_ends_at sendiri tidak memblokir. FreePass tidak masuk kedua keadaan itu.
 */
final class SubscriptionNotice
{
    public function isBlocked(Tenant $tenant): bool
    {
        if ($tenant->is_freepass) {
            return false;
        }

        return $tenant->grace_ends_at !== null
            && $tenant->grace_ends_at->toDateString() < today()->toDateString();
    }

    public function isInGrace(Tenant $tenant): bool
    {
        if ($tenant->is_freepass) {
            return false;
        }

        if ($tenant->subscription_ends_at === null || $tenant->grace_ends_at === null) {
            return false;
        }

        $today = today()->toDateString();

        return $tenant->subscription_ends_at->toDateString() < $today
            && $tenant->grace_ends_at->toDateString() >= $today;
    }

    public function message(Tenant $tenant): ?string
    {
        if (! $this->isInGrace($tenant) || $tenant->grace_ends_at === null) {
            return null;
        }

        $until = $tenant->grace_ends_at->copy()->locale('id')->translatedFormat('j F Y');

        return 'Masa langganan sudah berakhir. Akses masih penuh selama masa tenggang sampai '
            .$until
            .'. Segera lakukan pembayaran agar akses tidak diblokir. Hubungi pemilik platform bila butuh bantuan.';
    }
}
