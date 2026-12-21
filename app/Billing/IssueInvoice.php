<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class IssueInvoice
{
    public function issueRenewalIfDue(Tenant $tenant): ?Invoice
    {
        if (! app(InvoiceSchedule::class)->shouldSchedule($tenant)) {
            return null;
        }

        if ($tenant->subscription_ends_at === null) {
            return null;
        }

        $opensOn = $tenant->subscription_ends_at->copy()->subDays(7)->startOfDay();

        if (today()->lt($opensOn)) {
            return null;
        }

        $period = app(SubscriptionCalendar::class)->nextPeriod($tenant);

        return $this->create($tenant, $period->start, $period->end, $period->due, reuseExisting: true);
    }

    public function create(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        Carbon $due,
        bool $reuseExisting = false,
    ): Invoice {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();
        $due = $due->copy()->startOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'period_end' => 'Akhir periode tidak boleh sebelum awal periode.',
            ]);
        }

        $invoice = DB::transaction(function () use ($tenant, $start, $end, $due, $reuseExisting): Invoice {
            $locked = Tenant::query()->with('plan')->whereKey($tenant->id)->lockForUpdate()->first();

            if (! $locked instanceof Tenant) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Tenant tidak ditemukan.',
                ]);
            }

            if ($locked->is_freepass || $locked->plan?->is_freepass) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Tenant FreePass tidak dibuatkan invoice.',
                ]);
            }

            $existing = Invoice::query()
                ->where('tenant_id', $locked->id)
                ->whereDate('period_start', $start->toDateString())
                ->first();

            if ($existing instanceof Invoice) {
                if ($reuseExisting) {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'period_start' => 'Invoice untuk periode ini sudah ada.',
                ]);
            }

            $quote = InvoiceQuote::forTenant($locked);

            return Invoice::query()->create([
                'tenant_id' => $locked->id,
                'plan_id' => $locked->plan_id,
                'number' => app(InvoiceNumberGenerator::class)->next(),
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'amount_idr' => $quote->planAmount,
                'addon_amount_idr' => $quote->addonAmount,
                'status' => InvoiceStatus::Unpaid,
                'due_at' => $due->toDateString(),
                'paid_at' => null,
            ]);
        });

        if ($invoice->wasRecentlyCreated) {
            app(InvoiceMailer::class)->send($invoice);
        }

        return $invoice;
    }
}
