<?php

namespace Database\Factories;

use App\Billing\InvoiceNumber;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = today();

        return [
            'tenant_id' => Tenant::factory(),
            'plan_id' => Plan::factory(),
            'number' => app(InvoiceNumber::class)->next((int) now()->year),
            'period_start' => $start->toDateString(),
            'period_end' => $start->copy()->addMonth()->subDay()->toDateString(),
            'amount_idr' => 150_000,
            'addon_amount_idr' => 0,
            'status' => InvoiceStatus::Unpaid,
            'due_at' => $start->toDateString(),
            'paid_at' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->id,
            'plan_id' => $tenant->plan_id ?? Plan::factory(),
        ]);
    }
}
