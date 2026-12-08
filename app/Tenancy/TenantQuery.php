<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu-satunya tempat di app/ yang melepas scope tenant.
 * Pemanggil wajib menyebut tenant-nya, atau platform (tenant_id null).
 */
final class TenantQuery
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    public static function forTenant(string $model, int|string $tenantId): Builder
    {
        /** @var TModel $instance */
        $instance = new $model;

        return $model::query()
            ->withoutGlobalScope('tenant')
            ->where($instance->qualifyColumn('tenant_id'), (int) $tenantId);
    }

    /**
     * Akun platform, misalnya super admin: tenant_id NULL.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    public static function forPlatform(string $model): Builder
    {
        /** @var TModel $instance */
        $instance = new $model;

        return $model::query()
            ->withoutGlobalScope('tenant')
            ->whereNull($instance->qualifyColumn('tenant_id'));
    }

    /**
     * Baca satu baris apa adanya, termasuk milik tenant lain.
     * Dipakai pemeriksaan integritas (mentor dan siswa harus satu bimbel).
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel|null
     */
    public static function findAny(string $model, int|string $id): ?Model
    {
        /** @var TModel|null $found */
        $found = $model::query()->withoutGlobalScope('tenant')->find($id);

        return $found;
    }
}
