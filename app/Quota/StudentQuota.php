<?php

namespace App\Quota;

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantQuery;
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
            return TenantQuery::forTenant(User::class, $tenant->id)
                ->where('is_active', true)
                ->role(RoleName::Siswa->value)
                ->count();
        } finally {
            setPermissionsTeamId($previous);
            auth()->user()?->unsetRelation('roles');
            auth()->user()?->unsetRelation('permissions');
        }
    }

    public function canAddStudents(Tenant $tenant, int $count): bool
    {
        if ($count < 1) {
            return true;
        }

        return $this->used($tenant) + $count <= $this->limit($tenant);
    }

    public function isNearLimit(Tenant $tenant): bool
    {
        $limit = $this->limit($tenant);

        return $limit > 0 && $this->used($tenant) * 10 >= $limit * 9;
    }

    public function usageLabel(Tenant $tenant): string
    {
        $used = $this->used($tenant);
        $limit = $this->limit($tenant);
        $label = "Siswa aktif: {$used}/{$limit}.";

        if ($this->isNearLimit($tenant)) {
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

        if ($this->canAddStudents($tenant, $additional)) {
            return;
        }

        throw ValidationException::withMessages([
            'is_active' => $this->blockedMessage($tenant, $this->used($tenant), $this->limit($tenant)),
        ]);
    }
}
