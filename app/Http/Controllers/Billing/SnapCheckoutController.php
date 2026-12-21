<?php

namespace App\Http\Controllers\Billing;

use App\Billing\MidtransGateway;
use App\Billing\SnapCheckout;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SnapCheckoutController extends Controller
{
    public function show(Request $request, Tenant $tenant, Invoice $invoice, SnapCheckout $checkout, MidtransGateway $gateway): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($gateway->enabled(), 404);

        $payment = $checkout->start($user, $invoice);

        return view('billing.snap', [
            'tenant' => $tenant,
            'invoice' => $invoice,
            'payment' => $payment,
            'clientKey' => $gateway->clientKey(),
            'snapScript' => $gateway->snapScriptUrl(),
            'successUrl' => route('tenant.invoices.result', [$tenant, $invoice, 'selesai']),
            'pendingUrl' => route('tenant.invoices.result', [$tenant, $invoice, 'menunggu']),
            'errorUrl' => route('tenant.invoices.result', [$tenant, $invoice, 'gagal']),
        ]);
    }

    public function result(Request $request, Tenant $tenant, Invoice $invoice, string $result): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('view', $invoice), 403);
        abort_unless(in_array($result, ['selesai', 'menunggu', 'gagal'], true), 404);

        $invoice->refresh();

        return view('billing.payment-result', [
            'tenant' => $tenant,
            'invoice' => $invoice,
            'result' => $result,
        ]);
    }
}
