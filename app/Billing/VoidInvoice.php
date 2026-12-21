<?php

namespace App\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VoidInvoice
{
    public function void(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Void) {
                return $locked;
            }

            if ($locked->status === InvoiceStatus::Paid) {
                throw ValidationException::withMessages([
                    'status' => 'Invoice yang sudah lunas tidak bisa dibatalkan.',
                ]);
            }

            $locked->forceFill([
                'status' => InvoiceStatus::Void,
            ])->save();

            return $locked;
        });
    }
}
