<?php

namespace App\Billing;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\View;

final class InvoicePdf
{
    public function html(Invoice $invoice): string
    {
        $invoice->loadMissing(['tenant', 'plan']);

        return View::make('invoices.pdf', [
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
            'plan' => $invoice->plan,
        ])->render();
    }

    public function bytes(Invoice $invoice): string
    {
        return Pdf::loadHTML($this->html($invoice))->output();
    }
}
