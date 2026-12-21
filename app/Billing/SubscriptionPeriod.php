<?php

namespace App\Billing;

use App\Enums\PlanInterval;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Periode tagihan dan perpanjangan langganan.
 * grace_ends_at selalu dihitung ulang dari akhir periode yang berlaku.
 */
final class SubscriptionPeriod
{
    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function next(Tenant $tenant, Plan $plan): array
    {
        $anchor = $tenant->subscription_ends_at?->toImmutable()->startOfDay();
        $start = $anchor !== null && $anchor->greaterThanOrEqualTo(today())
            ? $anchor->addDay()
            : CarbonImmutable::parse(today())->startOfDay();

        $end = $plan->interval === PlanInterval::Yearly
            ? $start->addYear()->subDay()
            : $start->addMonth()->subDay();

        return [$start, $end];
    }

    public function extend(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $tenant = Tenant::query()->whereKey($invoice->tenant_id)->lockForUpdate()->first();

            if (! $tenant instanceof Tenant) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Tenant invoice tidak ditemukan.',
                ]);
            }

            $tenant->loadMissing('plan');

            if ($tenant->is_freepass || $tenant->plan?->is_freepass) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Tenant FreePass tidak diperpanjang lewat pembayaran.',
                ]);
            }

            $periodEnd = $invoice->period_end->toImmutable()->startOfDay();
            $current = $tenant->subscription_ends_at?->toImmutable()->startOfDay();
            $newEnd = $current !== null && $current->greaterThan($periodEnd) ? $current : $periodEnd;

            $tenant->forceFill([
                'subscription_ends_at' => $newEnd->toDateString(),
                'grace_ends_at' => $newEnd->addMonthsNoOverflow(3)->toDateString(),
            ])->save();
        });
    }
}
