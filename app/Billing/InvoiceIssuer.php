<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Notifications\InvoiceIssuedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InvoiceIssuer
{
    public function __construct(
        private readonly InvoiceSchedule $schedule,
        private readonly InvoiceNumber $numbers,
        private readonly SubscriptionPeriod $periods,
    ) {}

    public function issue(Tenant $tenant): Invoice
    {
        $tenant->loadMissing('plan');

        if (! $this->schedule->shouldSchedule($tenant)) {
            throw ValidationException::withMessages([
                'tenant_id' => 'Tenant FreePass atau nonaktif tidak dibuatkan invoice.',
            ]);
        }

        $plan = $tenant->plan;

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'Tenant belum punya paket.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $plan): Invoice {
            $open = Invoice::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', InvoiceStatus::Unpaid->value)
                ->lockForUpdate()
                ->exists();

            if ($open) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Masih ada invoice yang belum lunas untuk tenant ini.',
                ]);
            }

            [$start, $end] = $this->periods->next($tenant, $plan);
            $addon = $tenant->online_class_addon ? (int) $plan->addon_price_idr : 0;

            $invoice = Invoice::query()->create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'number' => $this->numbers->next((int) now()->year),
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'amount_idr' => (int) $plan->price_idr,
                'addon_amount_idr' => $addon,
                'status' => InvoiceStatus::Unpaid,
                'due_at' => $start->toDateString(),
            ]);

            $admin = $tenant->primaryAdmin();

            if ($admin !== null && filled($admin->email)) {
                $admin->notify(new InvoiceIssuedNotification((int) $invoice->id));
            }

            return $invoice;
        });
    }
}
