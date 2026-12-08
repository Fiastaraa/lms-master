<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class TenantBuilder extends Builder
{
    /**
     * tenant_id tidak boleh diubah lewat update massal.
     * Peristiwa model tidak jalan di jalur ini, jadi kolomnya dibuang di sini.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values)
    {
        unset($values['tenant_id']);

        if ($values === []) {
            return 0;
        }

        return parent::update($values);
    }
}
