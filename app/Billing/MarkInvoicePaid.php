<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MarkInvoicePaid
{
    public function manual(Invoice $invoice, string $note): Invoice
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages([
                'manual_note' => 'Catatan pembayaran wajib diisi.',
            ]);
        }

        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages([
                'manual_note' => 'Catatan pembayaran terlalu panjang.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $note): Invoice {
            $locked = Invoice::query()->with('plan')->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof Invoice) {
                throw ValidationException::withMessages([
                    'manual_note' => 'Invoice tidak ditemukan.',
                ]);
            }

            if ($locked->status === InvoiceStatus::Paid) {
                return $locked;
            }

            if ($locked->status !== InvoiceStatus::Unpaid) {
                throw ValidationException::withMessages([
                    'manual_note' => 'Hanya invoice yang belum lunas yang bisa ditandai lunas.',
                ]);
            }

            $tenant = Tenant::query()->with('plan')->whereKey($locked->tenant_id)->lockForUpdate()->first();

            if (! $tenant instanceof Tenant) {
                throw ValidationException::withMessages([
                    'manual_note' => 'Tenant tidak ditemukan.',
                ]);
            }

            if ($tenant->is_freepass || $tenant->plan?->is_freepass || $locked->plan?->is_freepass) {
                throw ValidationException::withMessages([
                    'manual_note' => 'Tenant FreePass tidak diperpanjang lewat pembayaran.',
                ]);
            }

            $plan = $locked->plan ?? $tenant->plan;

            if ($plan === null) {
                throw ValidationException::withMessages([
                    'manual_note' => 'Paket invoice tidak ditemukan.',
                ]);
            }

            Payment::query()->create([
                'tenant_id' => $tenant->id,
                'invoice_id' => $locked->id,
                'payment_type' => 'manual',
                'transaction_status' => 'paid',
                'paid_at' => now(),
                'manual_note' => $note,
                'raw_payload' => [
                    'source' => 'manual',
                    'note' => $note,
                ],
            ]);

            $locked->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
            ])->save();

            app(SubscriptionExtension::class)->extend($tenant, $plan->interval);

            return $locked->fresh(['plan', 'tenant', 'payments']) ?? $locked;
        });
    }
}
