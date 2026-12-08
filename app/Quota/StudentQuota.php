<?php

namespace App\Quota;

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Kuota siswa aktif = plans.student_limit.
 * FreePass memakai angka paket itu, bukan kuota tak terbatas.
 * Siswa nonaktif tidak dihitung.
 */
class StudentQuota
{
    public function limit(Tenant $tenant): int
    {
        $tenant->loadMissing('plan');
        $limit = $tenant->plan?->student_limit;

        return $limit === null ? 500 : (int) $limit;
    }

    public function used(Tenant $tenant): int
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);

        try {
            return User::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->role(RoleName::Siswa->value)
                ->count();
        } finally {
            setPermissionsTeamId($previous);
            auth()->user()?->unsetRelation('roles');
            auth()->user()?->unsetRelation('permissions');
        }
    }

    public function usageLabel(Tenant $tenant): string
    {
        $used = $this->used($tenant);
        $limit = $this->limit($tenant);
        $label = "Siswa aktif: {$used}/{$limit}.";

        if ($limit > 0 && $used * 10 >= $limit * 9) {
            $label .= ' Kuota hampir penuh.';
        }

        return $label;
    }

    public function blockedMessage(Tenant $tenant, int $used, int $limit): string
    {
        $message = "Kuota siswa aktif pada paket ini sudah penuh ({$used}/{$limit}). Tidak ada data yang disimpan. Nonaktifkan siswa lain atau naikkan batas paket.";

        if ($tenant->is_freepass) {
            $message .= ' Status FreePass tidak menambah kuota.';
        }

        return $message;
    }

    public function assertCanActivate(Tenant $tenant, int $additional = 1): void
    {
        if ($additional < 1) {
            return;
        }

        $limit = $this->limit($tenant);
        $used = $this->used($tenant);

        if ($used + $additional <= $limit) {
            return;
        }

        throw ValidationException::withMessages([
            'is_active' => $this->blockedMessage($tenant, $used, $limit),
        ]);
    }
}
