<?php

namespace App\Billing;

use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

/**
 * Harga yang dibekukan ke invoice.
 *
 * price_idr sudah harga satu interval paket (bulanan atau tahunan).
 * Diskon tahunan tidak dihitung ulang di sini supaya tidak mengurangi
 * harga yang sudah diskon. addon_price_idr ditambahkan sekali per invoice
 * bila flag tenant aktif.
 */
final class InvoiceQuote
{
    public function __construct(
        public readonly int $planAmount,
        public readonly int $addonAmount,
    ) {}

    public function total(): int
    {
        return $this->planAmount + $this->addonAmount;
    }

    public static function forTenant(Tenant $tenant): self
    {
        $plan = $tenant->plan;

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'Tenant belum punya paket.',
            ]);
        }

        $addon = $tenant->online_class_addon ? (int) $plan->addon_price_idr : 0;

        return new self((int) $plan->price_idr, $addon);
    }
}
