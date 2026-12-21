<?php

namespace App\Billing;

use App\Enums\PlanInterval;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Satu tempat untuk hitung tanggal langganan.
 *
 * Hari pada subscription_ends_at masih masa aktif. Perpanjangan menumpuk
 * dari tanggal itu bila masih hari ini atau nanti, dan dari hari ini bila
 * tanggal itu sudah lewat (masa tenggang). grace_ends_at selalu
 * subscription_ends_at + 3 bulan. Jatuh tempo sendiri tidak memblokir.
 */
final class SubscriptionCalendar
{
    public function anchor(Tenant $tenant): Carbon
    {
        $ends = $tenant->subscription_ends_at?->copy()->startOfDay();

        if ($ends !== null && $ends->greaterThanOrEqualTo(today())) {
            return $ends;
        }

        return today()->copy();
    }

    public function addInterval(Carbon $from, PlanInterval $interval): Carbon
    {
        return $interval === PlanInterval::Yearly
            ? $from->copy()->startOfDay()->addYearNoOverflow()
            : $from->copy()->startOfDay()->addMonthNoOverflow();
    }

    public function graceEnd(Carbon $subscriptionEnds): Carbon
    {
        return $subscriptionEnds->copy()->startOfDay()->addMonthsNoOverflow(3);
    }

    public function nextPeriod(Tenant $tenant): BillingPeriod
    {
        $plan = $tenant->plan;

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'Tenant belum punya paket.',
            ]);
        }

        $ends = $tenant->subscription_ends_at?->copy()->startOfDay();

        if ($ends === null) {
            $start = today()->copy();

            return new BillingPeriod(
                $start,
                $this->addInterval($start, $plan->interval),
                $start->copy()->addDays(7),
            );
        }

        return new BillingPeriod(
            $ends->copy()->addDay(),
            $this->addInterval($ends, $plan->interval),
            $ends->copy(),
        );
    }
}
