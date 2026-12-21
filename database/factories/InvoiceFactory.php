<?php

namespace Database\Factories;

use App\Billing\InvoiceNumberGenerator;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    private static int $periodCursor = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(++self::$periodCursor)->startOfDay();

        return [
            'tenant_id' => Tenant::factory(),
            'number' => null,
            'plan_id' => null,
            'period_start' => $start->toDateString(),
            'period_end' => $start->copy()->addMonthNoOverflow()->toDateString(),
            'amount_idr' => 150_000,
            'addon_amount_idr' => 0,
            'status' => InvoiceStatus::Unpaid,
            'due_at' => $start->toDateString(),
            'paid_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Invoice $invoice): void {
            if ($invoice->plan_id === null && $invoice->tenant_id !== null) {
                $invoice->plan_id = Tenant::query()->whereKey($invoice->tenant_id)->value('plan_id');
            }

            if (! is_string($invoice->number) || $invoice->number === '') {
                $invoice->number = app(InvoiceNumberGenerator::class)->next();
            }
        });
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->id,
            'plan_id' => $tenant->plan_id,
        ]);
    }
}
