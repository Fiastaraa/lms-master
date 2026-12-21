<?php

namespace App\Billing;

use App\Mail\InvoiceIssuedMail;
use App\Models\Invoice;
use Illuminate\Support\Facades\Mail;

final class InvoiceMailer
{
    public function send(Invoice $invoice): void
    {
        $invoice->loadMissing('tenant');
        $tenant = $invoice->tenant;

        if ($tenant === null) {
            return;
        }

        $email = app(TenantBillingContact::class)->email($tenant);

        if ($email === null) {
            return;
        }

        Mail::to($email)->queue(new InvoiceIssuedMail($invoice));
    }
}
