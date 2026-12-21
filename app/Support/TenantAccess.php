<?php

namespace App\Support;

use App\Auth\LoginMessages;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;

/**
 * Titik cek akses tenant saat login.
 *
 * subscription_ends_at sendiri tidak memblokir. Selama masa tenggang
 * akses tetap penuh dan halaman menampilkan peringatan. Yang memblokir:
 * status nonaktif, atau grace_ends_at yang sudah lewat hari ini.
 * FreePass hanya melewati pemblokiran tanggal, bukan status nonaktif.
 * Hari pada grace_ends_at masih boleh masuk.
 */
class TenantAccess
{
    public function graceWarning(Tenant $tenant): ?string
    {
        if ($tenant->is_freepass || $tenant->plan?->is_freepass) {
            return null;
        }

        if ($this->blockReason($tenant) !== null) {
            return null;
        }

        $ends = $tenant->subscription_ends_at;

        if ($ends === null || $ends->toDateString() >= today()->toDateString()) {
            return null;
        }

        $until = $tenant->grace_ends_at?->format('d-m-Y') ?? 'tenggang tiga bulan';

        return 'Langganan berakhir pada '.$ends->format('d-m-Y').'. Akses tetap penuh sampai '.$until.'. Hubungi pemilik platform untuk memperpanjang.';
    }

    public function blockReason(Tenant $tenant): ?string
    {
        if ($tenant->status === TenantStatus::Inactive) {
            return LoginMessages::INACTIVE_TENANT;
        }

        if ($tenant->is_freepass) {
            return null;
        }

        if ($tenant->grace_ends_at !== null && $tenant->grace_ends_at->toDateString() < today()->toDateString()) {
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
