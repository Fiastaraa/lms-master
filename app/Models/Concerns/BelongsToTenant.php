<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use App\Tenancy\TenantBuilder;
use App\Tenancy\TenantMismatchException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Isolasi tenant untuk model yang punya kolom tenant_id.
 *
 * Scope hanya aktif bila ada tenant pada TenantContext. Tanpa konteks
 * (panel super admin, seeder, queue tanpa tenant) query tidak difilter,
 * supaya platform tetap bisa membaca lintas tenant secara sadar.
 *
 * Saat konteks aktif, tenant_id yang tidak sama ditolak. Setelah baris
 * tersimpan, tenant_id tidak boleh dipindahkan.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                return;
            }

            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
        });

        static::saving(function (Model $model): void {
            $contextId = TenantContext::id();
            $explicit = self::normalizeTenantId($model->getAttribute('tenant_id'));

            if ($explicit !== null) {
                $model->setAttribute('tenant_id', $explicit);
            }

            if ($model->exists && $model->isDirty('tenant_id')) {
                $original = self::normalizeTenantId($model->getOriginal('tenant_id'));

                if ($original === null || $explicit === null || $original !== $explicit) {
                    throw new TenantMismatchException('tenant_id tidak boleh dipindahkan ke bimbel lain.');
                }
            }

            if ($contextId === null) {
                return;
            }

            if (! $model->exists) {
                if ($explicit === null) {
                    $model->setAttribute('tenant_id', $contextId);

                    return;
                }

                if ($explicit !== $contextId) {
                    throw new TenantMismatchException('tenant_id tidak cocok dengan bimbel yang sedang aktif.');
                }

                return;
            }

            $original = self::normalizeTenantId($model->getOriginal('tenant_id'));

            if ($original === null || $original !== $contextId) {
                throw new TenantMismatchException('Data itu milik bimbel lain.');
            }
        });

        static::deleting(function (Model $model): void {
            $contextId = TenantContext::id();

            if ($contextId === null) {
                return;
            }

            $rowTenant = self::normalizeTenantId($model->getAttribute('tenant_id'));

            if ($rowTenant === null || $rowTenant !== $contextId) {
                throw new TenantMismatchException('Data itu milik bimbel lain.');
            }
        });
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public function newEloquentBuilder($query): TenantBuilder
    {
        return new TenantBuilder($query);
    }

    private static function normalizeTenantId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/\A[0-9]+\z/', $value) === 1) {
            return (int) $value;
        }

        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        throw new TenantMismatchException('tenant_id tidak valid.');
    }
}
