<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class SnapCheckout
{
    public function __construct(
        private readonly MidtransGateway $gateway,
        private readonly SnapTokenClient $tokens,
    ) {}

    public function start(User $actor, Invoice $invoice): Payment
    {
        if (! $actor->can('view', $invoice) || ! $actor->can('pay', $invoice)) {
            throw new AuthorizationException('Anda tidak bisa membayar tagihan ini.');
        }

        if (! $this->gateway->enabled()) {
            throw ValidationException::withMessages([
                'midtrans' => 'Pembayaran online belum diaktifkan. Gunakan invoice manual.',
            ]);
        }

        if ($invoice->status !== InvoiceStatus::Unpaid) {
            throw ValidationException::withMessages([
                'status' => 'Hanya invoice yang belum lunas yang bisa dibayar.',
            ]);
        }

        $invoice->loadMissing('tenant');

        $token = $this->tokens->token([
            'transaction_details' => [
                'order_id' => $invoice->number,
                'gross_amount' => $invoice->totalIdr(),
            ],
            'customer_details' => [
                'first_name' => $invoice->tenant?->name,
                'email' => $actor->email,
            ],
        ]);

        return Payment::query()->updateOrCreate(
            ['midtrans_order_id' => $invoice->number],
            [
                'tenant_id' => $invoice->tenant_id,
                'invoice_id' => $invoice->id,
                'snap_token' => $token,
                'payment_type' => 'snap',
                'transaction_status' => 'pending',
            ],
        );
    }
}
