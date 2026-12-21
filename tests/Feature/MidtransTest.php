<?php

use App\Authorization\RoleName;
use App\Billing\MidtransGateway;
use App\Billing\SnapTokenClient;
use App\Enums\InvoiceStatus;
use App\Filament\App\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Notifications\InvoicePaidNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    Notification::fake();

    $this->app->instance(SnapTokenClient::class, new class implements SnapTokenClient
    {
        public function token(array $params): string
        {
            return 'snap-token-uji';
        }
    });
});

function midtransInvoice(Tenant $tenant, int $amount = 150_000): Invoice
{
    return Invoice::factory()->forTenant($tenant)->create([
        'amount_idr' => $amount,
        'addon_amount_idr' => 0,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function midtransPayload(string $orderId, string $statusCode, string $grossAmount, string $transactionStatus, string $serverKey, array $extra = []): array
{
    $payload = array_merge([
        'order_id' => $orderId,
        'status_code' => $statusCode,
        'gross_amount' => $grossAmount,
        'transaction_status' => $transactionStatus,
        'payment_type' => 'bank_transfer',
    ], $extra);

    $payload['signature_key'] = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

    return $payload;
}

it('hides online payment until both Midtrans keys exist and never sends the server key to the browser', function () {
    $plan = Plan::factory()->create(['price_idr' => 150_000, 'addon_price_idr' => 0]);
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-bayar', 'plan_id' => $plan->id]);
    $invoice = midtransInvoice($tenant);
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant, ['email' => 'admin-bayar@ktn.test']);

    config([
        'midtrans.server_key' => null,
        'midtrans.client_key' => null,
    ]);

    expect(app(MidtransGateway::class)->enabled())->toBeFalse();

    Livewire::test(ListInvoices::class)->assertDontSee('/tagihan/'.$invoice->id.'/bayar');
    $this->get(route('tenant.invoices.pay', [$tenant, $invoice]))->assertNotFound();

    config([
        'midtrans.server_key' => 'SB-Mid-server-secret',
        'midtrans.client_key' => 'SB-Mid-client-public',
        'midtrans.is_production' => false,
    ]);

    Livewire::test(ListInvoices::class)->assertSee('/tagihan/'.$invoice->id.'/bayar');

    $this->get(route('tenant.invoices.pay', [$tenant, $invoice]))
        ->assertOk()
        ->assertSee('snap-token-uji')
        ->assertSee('SB-Mid-client-public')
        ->assertSee('app.sandbox.midtrans.com/snap/snap.js')
        ->assertDontSee('SB-Mid-server-secret');

    expect($invoice->fresh()->payments()->first())
        ->not->toBeNull()
        ->midtrans_order_id->toBe($invoice->number)
        ->snap_token->toBe('snap-token-uji')
        ->transaction_status->toBe('pending');

    $this->get(route('tenant.invoices.result', [$tenant, $invoice, 'menunggu']))
        ->assertOk()
        ->assertSee('masih menunggu');

    $other = Tenant::factory()->create(['slug' => 'bimbel-bukan', 'plan_id' => $plan->id]);
    $foreign = midtransInvoice($other);
    $this->get(route('tenant.invoices.pay', [$tenant, $foreign]))->assertNotFound();

    $guru = actingAsTenantUser(RoleName::Guru, $tenant);
    expect($guru->can('pay', $invoice))->toBeFalse();
    $this->get(route('tenant.invoices.pay', [$tenant, $invoice]))->assertForbidden();

    $freepass = Tenant::factory()->freepass()->create(['slug' => 'bimbel-bebas-bayar']);
    actingAsTenantUser(RoleName::AdminTenant, $freepass);
    Livewire::test(ListInvoices::class)->assertDontSee('/tagihan/');
});

it('accepts a signed settlement once, ignores repeats and non-paid statuses, and rejects a bad signature', function () {
    config([
        'midtrans.server_key' => 'SB-Mid-server-secret',
        'midtrans.client_key' => 'SB-Mid-client-public',
        'midtrans.notification_per_minute' => 20,
    ]);

    $plan = Plan::factory()->create();
    $tenant = Tenant::factory()->create([
        'plan_id' => $plan->id,
        'subscription_ends_at' => today()->subDays(3),
    ]);
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant, ['email' => 'admin-notif@ktn.test']);
    $invoice = midtransInvoice($tenant, 200_000);

    $this->post(route('midtrans.notification'), ['order_id' => $invoice->number])
        ->assertForbidden();

    $pending = midtransPayload($invoice->number, '201', '200000.00', 'pending', 'SB-Mid-server-secret');
    $this->post(route('midtrans.notification'), $pending)->assertOk();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid)
        ->and($tenant->fresh()->subscription_ends_at->toDateString())->toBe(today()->subDays(3)->toDateString());

    foreach (['expire', 'cancel', 'deny'] as $status) {
        $this->post(route('midtrans.notification'), midtransPayload($invoice->number, '202', '200000.00', $status, 'SB-Mid-server-secret'))
            ->assertOk();
    }

    $this->post(route('midtrans.notification'), midtransPayload($invoice->number, '200', '200000.00', 'capture', 'SB-Mid-server-secret', [
        'fraud_status' => 'deny',
    ]))->assertOk();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid);

    $settlement = midtransPayload($invoice->number, '200', '200000.00', 'settlement', 'SB-Mid-server-secret');
    $this->post(route('midtrans.notification'), $settlement)->assertOk();

    $paid = $invoice->fresh();
    $ends = $paid->tenant->subscription_ends_at->toDateString();
    $grace = $paid->tenant->grace_ends_at->toDateString();

    expect($paid->status)->toBe(InvoiceStatus::Paid)
        ->and($ends)->toBe($paid->period_end->toDateString())
        ->and($grace)->toBe($paid->period_end->copy()->addMonthsNoOverflow(3)->toDateString())
        ->and($paid->payments)->toHaveCount(1);

    Notification::assertSentTo($admin, InvoicePaidNotification::class);

    $this->post(route('midtrans.notification'), $settlement)->assertOk();

    expect($invoice->fresh()->tenant->subscription_ends_at->toDateString())->toBe($ends)
        ->and($invoice->fresh()->payments)->toHaveCount(1);

    $other = midtransInvoice($tenant, 80_000);
    $this->post(route('midtrans.notification'), midtransPayload($other->number, '200', '1.00', 'settlement', 'SB-Mid-server-secret'))
        ->assertOk();
    expect($other->fresh()->status)->toBe(InvoiceStatus::Unpaid);

    $capture = midtransInvoice($tenant, 90_000);
    $this->post(route('midtrans.notification'), midtransPayload($capture->number, '200', '90000.00', 'capture', 'SB-Mid-server-secret', [
        'fraud_status' => 'accept',
    ]))->assertOk();
    expect($capture->fresh()->status)->toBe(InvoiceStatus::Paid);

    config(['midtrans.notification_per_minute' => 2]);
    RateLimiter::clear('midtrans-notification:127.0.0.1');
    $noise = midtransInvoice($tenant, 10_000);
    $body = midtransPayload($noise->number, '201', '10000.00', 'pending', 'SB-Mid-server-secret');
    $this->post(route('midtrans.notification'), $body)->assertOk();
    $this->post(route('midtrans.notification'), $body)->assertOk();
    $this->post(route('midtrans.notification'), $body)->assertStatus(429);
});
