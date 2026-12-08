<?php

namespace App\Billing;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tenant yang boleh masuk antrean invoice.
 *
 * Scheduler invoice (#27 / F9) harus memakai daftar ini. FreePass tidak
 * pernah dijadwalkan: flag tenant adalah sumber kebenaran, dan plan
 * FreePass ikut mengecualikan tenant walau flag-nya belum tersalin.
 */
class InvoiceSchedule
{
    public function shouldSchedule(Tenant $tenant): bool
    {
        if ($tenant->is_freepass) {
            return false;
        }

        if ($tenant->status !== TenantStatus::Active) {
            return false;
        }

        if ($tenant->plan?->is_freepass) {
            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, Tenant>
     */
    public function dueTenants(): Collection
    {
        return $this->query()->orderBy('id')->get();
    }

    /**
     * @return Builder<Tenant>
     */
    public function query(): Builder
    {
        return Tenant::query()
            ->with('plan')
            ->where('is_freepass', false)
            ->where('status', TenantStatus::Active)
            ->whereHas('plan', function (Builder $plan): void {
                $plan->where('is_freepass', false);
            });
    }
}
