<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'invoice_id' => null,
            'midtrans_order_id' => null,
            'snap_token' => null,
            'payment_type' => 'manual',
            'transaction_status' => 'paid',
            'raw_payload' => null,
            'paid_at' => now(),
            'manual_note' => 'Pembayaran manual',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Payment $payment): void {
            if ($payment->invoice_id !== null) {
                return;
            }

            $invoice = Invoice::factory()->create(
                $payment->tenant_id === null ? [] : ['tenant_id' => $payment->tenant_id],
            );

            $payment->invoice_id = $invoice->id;
            $payment->tenant_id = $invoice->tenant_id;
        });
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->id,
        ]);
    }
}
