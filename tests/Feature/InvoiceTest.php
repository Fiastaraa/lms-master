<?php

use App\Authorization\RoleName;
use App\Billing\InvoiceIssuer;
use App\Billing\InvoicePdf;
use App\Billing\MarkInvoicePaid;
use App\Enums\InvoiceStatus;
use App\Enums\PlanInterval;
use App\Filament\App\Resources\InvoiceResource\Pages\ListInvoices as AppListInvoices;
use App\Filament\Super\Resources\InvoiceResource\Pages\CreateInvoice;
use App\Filament\Super\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Notifications\InvoicePaidNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('issues a numbered invoice with plan and addon amounts, skips freepass, and extends the subscription once when marked paid', function () {
    Notification::fake();

    $plan = Plan::factory()->create([
        'name' => 'Paket Bulanan',
        'interval' => PlanInterval::Monthly,
        'price_idr' => 150_000,
        'addon_price_idr' => 50_000,
    ]);

    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel Alpha',
        'slug' => 'bimbel-alpha',
        'plan_id' => $plan->id,
        'online_class_addon' => true,
        'subscription_ends_at' => today()->addDays(10),
    ]);

    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'admin-alpha@ktn.test',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);

    $freepass = Tenant::factory()->freepass()->create(['name' => 'Bimbel FreePass', 'slug' => 'bimbel-free']);

    expect(fn () => app(InvoiceIssuer::class)->issue($freepass))
        ->toThrow(ValidationException::class);

    $invoice = app(InvoiceIssuer::class)->issue($tenant);

    $periodStart = today()->addDays(11);
    $periodEnd = $periodStart->copy()->addMonth()->subDay();

    expect($invoice->number)->toBe('INV-'.now()->year.'-0001')
        ->and($invoice->status)->toBe(InvoiceStatus::Unpaid)
        ->and($invoice->amount_idr)->toBe(150_000)
        ->and($invoice->addon_amount_idr)->toBe(50_000)
        ->and($invoice->totalIdr())->toBe(200_000)
        ->and($invoice->period_start->toDateString())->toBe($periodStart->toDateString())
        ->and($invoice->period_end->toDateString())->toBe($periodEnd->toDateString())
        ->and(Invoice::query()->where('tenant_id', $freepass->id)->exists())->toBeFalse();

    Notification::assertSentTo($admin, InvoiceIssuedNotification::class);

    $mail = (new InvoiceIssuedNotification($invoice->id))->toMail($admin);
    $attachment = $mail->rawAttachments[0] ?? null;

    expect($attachment)->not->toBeNull()
        ->and($attachment['name'])->toBe($invoice->number.'.pdf')
        ->and(str_starts_with($attachment['data'], '%PDF'))->toBeTrue();

    $html = app(InvoicePdf::class)->html($invoice);

    expect($html)->toContain('Bimbel Alpha')
        ->and($html)->toContain($invoice->period_start->format('d-m-Y'))
        ->and($html)->toContain($invoice->period_end->format('d-m-Y'))
        ->and($html)->toContain('Paket Bulanan')
        ->and($html)->toContain('Add-on kelas online')
        ->and($html)->toContain('Rp 200.000')
        ->and($html)->toContain('Belum lunas');

    $super = User::factory()->superAdmin()->create();
    $paid = app(MarkInvoicePaid::class)->mark($invoice, 'Transfer BCA', $super);

    $paid->tenant->refresh();

    expect($paid->status)->toBe(InvoiceStatus::Paid)
        ->and($paid->payments)->toHaveCount(1)
        ->and($paid->payments->first()->manual_note)->toBe('Transfer BCA')
        ->and($paid->tenant->subscription_ends_at->toDateString())->toBe($periodEnd->toDateString())
        ->and($paid->tenant->grace_ends_at->toDateString())->toBe($periodEnd->copy()->addMonthsNoOverflow(3)->toDateString());

    $again = app(MarkInvoicePaid::class)->mark($paid, 'Transfer BCA lagi', $super);
    $again->tenant->refresh();

    expect($again->payments)->toHaveCount(1)
        ->and($again->tenant->subscription_ends_at->toDateString())->toBe($periodEnd->toDateString());

    Notification::assertSentTo($admin, InvoicePaidNotification::class);

    expect(fn () => app(InvoiceIssuer::class)->issue($tenant))->not->toThrow(ValidationException::class);

    $second = Invoice::query()->where('tenant_id', $tenant->id)->where('status', InvoiceStatus::Unpaid)->first();

    expect($second)->not->toBeNull()
        ->and($second->number)->toBe('INV-'.now()->year.'-0002');
});

it('uses a yearly interval and keeps a later subscription end when the invoice period is shorter', function () {
    Notification::fake();

    $plan = Plan::factory()->yearly()->create([
        'price_idr' => 1_440_000,
        'addon_price_idr' => 0,
    ]);

    $tenant = Tenant::factory()->create([
        'plan_id' => $plan->id,
        'subscription_ends_at' => today()->addDays(10),
        'online_class_addon' => false,
    ]);

    $invoice = app(InvoiceIssuer::class)->issue($tenant);

    expect($invoice->addon_amount_idr)->toBe(0)
        ->and($invoice->amount_idr)->toBe(1_440_000)
        ->and($invoice->period_end->toDateString())->toBe($invoice->period_start->copy()->addYear()->subDay()->toDateString());

    $later = $invoice->period_end->copy()->addYear();

    $tenant->forceFill([
        'subscription_ends_at' => $later->toDateString(),
        'is_freepass' => false,
    ])->save();

    app(MarkInvoicePaid::class)->mark($invoice, 'Lunas tahunan');

    expect($tenant->fresh()->subscription_ends_at->toDateString())->toBe($later->toDateString())
        ->and($tenant->fresh()->grace_ends_at->toDateString())->toBe($later->copy()->addMonthsNoOverflow(3)->toDateString());
});

it('lets a super admin create and mark an invoice paid, and shows a tenant admin only their own invoices', function () {
    Notification::fake();

    $plan = Plan::factory()->create(['price_idr' => 100_000, 'addon_price_idr' => 0]);
    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel Tagihan',
        'slug' => 'bimbel-tagihan',
        'plan_id' => $plan->id,
    ]);
    $other = Tenant::factory()->create([
        'name' => 'Bimbel Lain',
        'slug' => 'bimbel-lain',
        'plan_id' => $plan->id,
    ]);
    $freepass = Tenant::factory()->freepass()->create(['slug' => 'bimbel-bebas']);

    $super = User::factory()->superAdmin()->create();
    $this->actingAs($super);
    setPermissionsTeamId(0);
    Filament::setCurrentPanel(Filament::getPanel('super'));

    Livewire::test(CreateInvoice::class)
        ->fillForm(['tenant_id' => $tenant->id])
        ->call('create')
        ->assertHasNoFormErrors();

    $invoice = Invoice::query()->where('tenant_id', $tenant->id)->first();
    $foreign = app(InvoiceIssuer::class)->issue($other);

    expect($invoice)->not->toBeNull();

    Livewire::test(ListInvoices::class)
        ->assertCanSeeTableRecords([$invoice, $foreign])
        ->callTableAction('markPaid', $invoice, ['manual_note' => 'Transfer Mandiri'])
        ->assertHasNoTableActionErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($tenant->fresh()->subscription_ends_at)->not->toBeNull()
        ->and($freepass->fresh()->subscription_ends_at)->toBeNull();

    $this->get('/super/invoices')->assertOk()->assertSee($invoice->number)->assertDontSee('Bimbel Bebas');

    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenant, ['email' => 'admin-tagihan@ktn.test']);

    expect($admin->can('view', $invoice))->toBeTrue()
        ->and($admin->can('view', $foreign))->toBeFalse()
        ->and($admin->can('create', Invoice::class))->toBeFalse();

    Livewire::test(AppListInvoices::class)
        ->assertCanSeeTableRecords([$invoice])
        ->assertCanNotSeeTableRecords([$foreign]);

    $this->get('/bimbel-tagihan/admin/invoices')
        ->assertOk()
        ->assertSee($invoice->number)
        ->assertDontSee($foreign->number);

    $guru = actingAsTenantUser(RoleName::Guru, $tenant);

    expect($guru->can('viewAny', Invoice::class))->toBeFalse();

    $this->get('/bimbel-tagihan/admin/invoices')->assertForbidden();
});
