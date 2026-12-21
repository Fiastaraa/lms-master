<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\InvoicePaidNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MarkInvoicePaid
{
    public function __construct(private readonly SubscriptionPeriod $periods) {}

    public function mark(Invoice $invoice, string $note, ?User $actor = null): Invoice
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages([
                'manual_note' => 'Catatan pelunasan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $note, $actor): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Paid) {
                return $locked;
            }

            if ($locked->status !== InvoiceStatus::Unpaid) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya invoice yang belum lunas yang bisa ditandai lunas.',
                ]);
            }

            $locked->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
            ])->save();

            Payment::query()->create([
                'tenant_id' => $locked->tenant_id,
                'invoice_id' => $locked->id,
                'payment_type' => 'manual',
                'transaction_status' => 'paid',
                'paid_at' => now(),
                'manual_note' => $note,
                'raw_payload' => $actor === null ? null : ['marked_by' => $actor->id],
            ]);

            $this->periods->extend($locked);

            $admin = $locked->tenant()->first()?->primaryAdmin();

            if ($admin !== null && filled($admin->email)) {
                $admin->notify(new InvoicePaidNotification((int) $locked->id));
            }

            return $locked->fresh() ?? $locked;
        });
    }
}
