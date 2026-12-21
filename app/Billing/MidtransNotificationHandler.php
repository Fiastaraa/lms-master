<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Notifications\InvoicePaidNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class MidtransNotificationHandler
{
    public function __construct(private readonly SubscriptionPeriod $periods) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        $serverKey = (string) config('midtrans.server_key');
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($serverKey === '' || ! $this->signatureMatches($orderId, $statusCode, $grossAmount, $signature, $serverKey)) {
            Log::warning('Notifikasi Midtrans ditolak karena signature tidak valid.', [
                'order_id' => $orderId,
            ]);

            throw new InvalidMidtransSignature('Signature Midtrans tidak valid.');
        }

        $invoice = Invoice::query()->where('number', $orderId)->first();

        if (! $invoice instanceof Invoice) {
            Log::warning('Notifikasi Midtrans tidak menemukan invoice.', [
                'order_id' => $orderId,
            ]);

            return;
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');
        $shouldPay = $this->shouldMarkPaid($transactionStatus, $fraudStatus);

        DB::transaction(function () use ($invoice, $payload, $grossAmount, $transactionStatus, $shouldPay): void {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->first();

            if (! $locked instanceof Invoice) {
                return;
            }

            Payment::query()->updateOrCreate(
                ['midtrans_order_id' => $locked->number],
                [
                    'tenant_id' => $locked->tenant_id,
                    'invoice_id' => $locked->id,
                    'payment_type' => (string) ($payload['payment_type'] ?? 'snap'),
                    'transaction_status' => $transactionStatus,
                    'raw_payload' => $payload,
                    'paid_at' => $shouldPay ? now() : null,
                ],
            );

            if (! $shouldPay || $locked->status === InvoiceStatus::Paid) {
                return;
            }

            if (! $this->amountMatches($locked, $grossAmount)) {
                Log::warning('Notifikasi Midtrans ditolak karena nominal tidak cocok.', [
                    'order_id' => $locked->number,
                ]);

                return;
            }

            if ($locked->status !== InvoiceStatus::Unpaid) {
                return;
            }

            $locked->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
            ])->save();

            $this->periods->extend($locked);

            $admin = $locked->tenant()->first()?->primaryAdmin();

            if ($admin !== null && filled($admin->email)) {
                $admin->notify(new InvoicePaidNotification((int) $locked->id));
            }
        });
    }

    private function signatureMatches(string $orderId, string $statusCode, string $grossAmount, string $signature, string $serverKey): bool
    {
        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return $signature !== '' && hash_equals($expected, $signature);
    }

    private function shouldMarkPaid(string $transactionStatus, string $fraudStatus): bool
    {
        if ($transactionStatus === 'settlement') {
            return true;
        }

        return $transactionStatus === 'capture' && ($fraudStatus === '' || $fraudStatus === 'accept');
    }

    private function amountMatches(Invoice $invoice, string $grossAmount): bool
    {
        if (preg_match('/\A\d+(?:\.\d{1,2})?\z/', $grossAmount) !== 1) {
            return false;
        }

        $received = number_format((float) $grossAmount, 2, '.', '');
        $expected = number_format($invoice->totalIdr(), 2, '.', '');

        return hash_equals($expected, $received);
    }
}
