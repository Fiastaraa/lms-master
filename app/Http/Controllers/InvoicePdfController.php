<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvoicePdfController extends Controller
{
    public function forTenant(Request $request, Tenant $tenant, Invoice $invoice): Response
    {
        $user = $request->user();

        if (! $user instanceof User || (int) $user->tenant_id !== (int) $tenant->id) {
            abort(403);
        }

        if ((int) $invoice->tenant_id !== (int) $tenant->id) {
            abort(404);
        }

        if (! $user->can('download', $invoice)) {
            abort(403);
        }

        return $this->pdf($invoice);
    }

    public function forSuper(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->tenant_id !== null || ! $user->can('download', $invoice)) {
            abort(403);
        }

        return $this->pdf($invoice);
    }

    private function pdf(Invoice $invoice): Response
    {
        $invoice->loadMissing(['tenant', 'plan']);

        return Pdf::loadView('invoices.pdf', ['invoice' => $invoice])
            ->setPaper('a4')
            ->download($invoice->number.'.pdf');
    }
}
