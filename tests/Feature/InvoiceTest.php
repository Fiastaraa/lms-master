<?php

use App\Authorization\RoleName;
use App\Billing\InvoiceNumberGenerator;
use App\Billing\IssueInvoice;
use App\Billing\MarkInvoicePaid;
use App\Enums\InvoiceStatus;
use App\Enums\PlanInterval;
use App\Filament\App\Resources\InvoiceResource\Pages\ListInvoices as AppListInvoices;
use App\Filament\Super\Resources\InvoiceResource\Pages\CreateInvoice;
use App\Filament\Super\Resources\InvoiceResource\Pages\ListInvoices as SuperListInvoices;
use App\Filament\Super\Resources\TenantResource\Pages\EditTenant;
use App\Mail\InvoiceIssuedMail;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function billingPlan(array $overrides = []): Plan
{
    return Plan::factory()->create(array_merge([
        'interval' => PlanInterval::Monthly,
        'price_idr' => 150_000,
        'yearly_discount_percent' => 0,
        'addon_price_idr' => 50_000,
        'has_online_class_addon' => true,
        'is_freepass' => false,
        'is_active' => true,
    ], $overrides));
}

function billingTenant(Plan $plan, array $overrides = []): Tenant
{
    return Tenant::factory()->create(array_merge([
        'plan_id' => $plan->id,
        'slug' => 'bimbel-'.fake()->unique()->numerify('###'),
        'is_freepass' => false,
        'online_class_addon' => false,
        'subscription_ends_at' => '2026-06-30',
        'grace_ends_at' => null,
    ], $overrides));
}

function billingAdmin(Tenant $tenant, RoleName $role = RoleName::AdminTenant): User
{
    $user = $role === RoleName::Siswa
        ? User::factory()->student()->create([
            'tenant_id' => $tenant->id,
            'username' => 'siswa'.$tenant->id,
            'password' => 'password',
        ])
        : User::factory()->create([
            'tenant_id' => $tenant->id,
            'email' => $role->value.'-'.$tenant->id.'@ktn.test',
            'password' => 'password',
        ]);
    $user->assignTenantRole($role);

    return $user->fresh();
}

it('allocates INV-YYYY-NNNN numbers per year without reuse', function () {
    $this->travelTo('2026-12-31 10:00:00');

    $first = app(InvoiceNumberGenerator::class)->next();
    $second = app(InvoiceNumberGenerator::class)->next();

    $this->travelTo('2027-01-02 10:00:00');
    $nextYear = app(InvoiceNumberGenerator::class)->next();

    expect($first)->toBe('INV-2026-0001')
        ->and($second)->toBe('INV-2026-0002')
        ->and($nextYear)->toBe('INV-2027-0001')
        ->and(collect([$first, $second, $nextYear])->unique())->toHaveCount(3);
});

it('rejects a duplicate invoice number', function () {
    $invoice = Invoice::factory()->create();

    expect(fn () => Invoice::factory()->create([
        'tenant_id' => $invoice->tenant_id,
        'plan_id' => $invoice->plan_id,
        'number' => $invoice->number,
        'period_start' => '2030-01-01',
        'period_end' => '2030-02-01',
        'due_at' => '2030-01-01',
    ]))->toThrow(QueryException::class);
});

it('bills the plan interval price and adds the online class addon once', function () {
    Mail::fake();
    $monthly = billingPlan();
    $plain = billingTenant($monthly, ['online_class_addon' => false]);
    $withAddon = billingTenant($monthly, ['online_class_addon' => true]);
    $yearlyPlan = billingPlan([
        'interval' => PlanInterval::Yearly,
        'price_idr' => 1_440_000,
        'yearly_discount_percent' => 20,
        'addon_price_idr' => 25_000,
    ]);
    $yearly = billingTenant($yearlyPlan, ['online_class_addon' => true]);

    $this->travelTo('2026-06-23 09:00:00');

    $base = app(IssueInvoice::class)->issueRenewalIfDue($plain->fresh('plan'));
    $addon = app(IssueInvoice::class)->issueRenewalIfDue($withAddon->fresh('plan'));
    $annual = app(IssueInvoice::class)->issueRenewalIfDue($yearly->fresh('plan'));

    expect($base->amount_idr)->toBe(150_000)
        ->and($base->addon_amount_idr)->toBe(0)
        ->and($base->totalIdr())->toBe(150_000)
        ->and($base->period_start->toDateString())->toBe('2026-07-01')
        ->and($base->period_end->toDateString())->toBe('2026-07-30')
        ->and($addon->amount_idr)->toBe(150_000)
        ->and($addon->addon_amount_idr)->toBe(50_000)
        ->and($addon->totalIdr())->toBe(200_000)
        ->and($annual->amount_idr)->toBe(1_440_000)
        ->and($annual->addon_amount_idr)->toBe(25_000)
        ->and($annual->period_end->toDateString())->toBe('2027-06-30');
});

it('keeps an issued invoice stable when the addon flag changes and bills the next one differently', function () {
    Mail::fake();
    $plan = billingPlan();
    $tenant = billingTenant($plan, ['online_class_addon' => false]);

    $this->travelTo('2026-06-23 09:00:00');
    $issued = app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan'));

    $tenant->update(['online_class_addon' => true]);
    $same = app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan'));

    $next = app(IssueInvoice::class)->create(
        $tenant->fresh('plan'),
        Carbon::parse('2026-08-01'),
        Carbon::parse('2026-08-31'),
        Carbon::parse('2026-08-01'),
    );

    expect($same->is($issued))->toBeTrue()
        ->and($issued->fresh()->addon_amount_idr)->toBe(0)
        ->and($next->addon_amount_idr)->toBe(50_000)
        ->and($next->totalIdr())->toBe(200_000);
});

it('never creates an invoice for a freepass tenant', function () {
    $tenant = Tenant::factory()->freepass()->create();

    expect(fn () => app(IssueInvoice::class)->create(
        $tenant,
        Carbon::parse('2026-07-01'),
        Carbon::parse('2026-07-31'),
        Carbon::parse('2026-07-01'),
    ))->toThrow(ValidationException::class);

    expect(app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan')))->toBeNull()
        ->and(Invoice::query()->count())->toBe(0);
});

it('extends from the current end while active and from today during grace, once', function () {
    Mail::fake();
    $plan = billingPlan();
    $tenant = billingTenant($plan);
    billingAdmin($tenant);

    $this->travelTo('2026-06-23 09:00:00');
    $invoice = app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan'));

    app(MarkInvoicePaid::class)->manual($invoice, 'Transfer BCA 23 Jun');

    expect($tenant->fresh()->subscription_ends_at->toDateString())->toBe('2026-07-30')
        ->and($tenant->fresh()->grace_ends_at->toDateString())->toBe('2026-10-30')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(Payment::query()->count())->toBe(1)
        ->and(Payment::query()->first()->manual_note)->toBe('Transfer BCA 23 Jun');

    app(MarkInvoicePaid::class)->manual($invoice->fresh(), 'Transfer dobel');

    expect($tenant->fresh()->subscription_ends_at->toDateString())->toBe('2026-07-30')
        ->and(Payment::query()->count())->toBe(1);

    $lateTenant = billingTenant($plan, ['subscription_ends_at' => '2026-06-30']);
    $this->travelTo('2026-06-23 09:00:00');
    $lateInvoice = app(IssueInvoice::class)->issueRenewalIfDue($lateTenant->fresh('plan'));
    $this->travelTo('2026-08-01 09:00:00');
    app(MarkInvoicePaid::class)->manual($lateInvoice, 'Transfer saat tenggang');

    expect($lateTenant->fresh()->subscription_ends_at->toDateString())->toBe('2026-09-01')
        ->and($lateTenant->fresh()->grace_ends_at->toDateString())->toBe('2026-12-01');
});

it('renders the invoice pdf fields and restricts download', function () {
    Mail::fake();
    $plan = billingPlan();
    $tenant = billingTenant($plan, ['name' => 'Bimbel Utara', 'slug' => 'bimbel-utara', 'online_class_addon' => true]);
    $other = billingTenant($plan, ['slug' => 'bimbel-selatan']);
    $admin = billingAdmin($tenant);
    $intruder = billingAdmin($other);
    $guru = billingAdmin($tenant, RoleName::Guru);
    $student = billingAdmin($tenant, RoleName::Siswa);
    $super = User::factory()->superAdmin()->create();

    $this->travelTo('2026-06-23 09:00:00');
    $invoice = app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan'));

    $html = view('invoices.pdf', ['invoice' => $invoice->load(['tenant', 'plan'])])->render();

    expect($html)->toContain($invoice->number)
        ->and($html)->toContain('Bimbel Utara')
        ->and($html)->toContain('1 Juli 2026')
        ->and($html)->toContain('30 Juli 2026')
        ->and($html)->toContain($plan->name)
        ->and($html)->toContain('Add-on kelas online')
        ->and($html)->toContain('Rp 200.000')
        ->and($html)->toContain('Belum lunas')
        ->and($html)->toContain('Jatuh tempo');

    $this->actingAs($admin)
        ->get(route('tenant.invoices.pdf', [$tenant, $invoice]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($intruder)
        ->get(route('tenant.invoices.pdf', [$other, $invoice]))
        ->assertNotFound();

    $this->actingAs($guru)
        ->get(route('tenant.invoices.pdf', [$tenant, $invoice]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('tenant.invoices.pdf', [$tenant, $invoice]))
        ->assertForbidden();

    $this->actingAs($intruder)
        ->get(route('super.invoices.pdf', $invoice))
        ->assertForbidden();

    $this->actingAs($super)
        ->get(route('super.invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('queues the invoice email on the database driver', function () {
    config(['queue.default' => 'database']);

    $plan = billingPlan();
    $tenant = billingTenant($plan);
    billingAdmin($tenant);

    $this->travelTo('2026-06-23 09:00:00');
    $invoice = app(IssueInvoice::class)->issueRenewalIfDue($tenant->fresh('plan'));

    expect($invoice)->not->toBeNull()
        ->and(new InvoiceIssuedMail($invoice))->toBeInstanceOf(ShouldQueue::class)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('payload'))->toContain('InvoiceIssuedMail');
});

it('lets super admin create and mark an invoice paid, and keeps tenant admins read-only', function () {
    Mail::fake();

    $plan = billingPlan(['addon_price_idr' => 40_000]);
    $tenant = billingTenant($plan, [
        'name' => 'Bimbel Bayar',
        'slug' => 'bimbel-bayar',
        'online_class_addon' => false,
    ]);
    $other = billingTenant($plan, ['slug' => 'bimbel-lain', 'name' => 'Bimbel Lain']);
    $free = Tenant::factory()->freepass()->create(['slug' => 'bebas-biaya', 'name' => 'Bebas Biaya']);
    billingAdmin($tenant);
    $freeAdmin = billingAdmin($free);
    $foreignInvoice = Invoice::factory()->forTenant($other)->create(['number' => 'INV-2026-0099']);

    $super = User::factory()->superAdmin()->create();
    $this->actingAs($super);
    setPermissionsTeamId(0);
    Filament::setCurrentPanel(Filament::getPanel('super'));

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm([
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status->value,
            'plan_id' => $plan->id,
            'is_freepass' => false,
            'online_class_addon' => true,
            'subscription_ends_at' => '2026-06-30',
            'primary_color' => '#112233',
            'secondary_color' => '#445566',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->fresh()->online_class_addon)->toBeTrue();

    $component = Livewire::test(CreateInvoice::class)
        ->fillForm([
            'tenant_id' => $free->id,
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-31',
            'due_at' => '2026-07-01',
        ])
        ->call('create');

    $component->assertHasFormErrors(['tenant_id']);

    expect(Invoice::query()->where('tenant_id', $free->id)->exists())->toBeFalse();

    Livewire::test(CreateInvoice::class)
        ->fillForm([
            'tenant_id' => $tenant->id,
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-31',
            'due_at' => '2026-06-30',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $invoice = Invoice::query()->where('tenant_id', $tenant->id)->first();

    expect($invoice)->not->toBeNull()
        ->and($invoice->addon_amount_idr)->toBe(40_000)
        ->and($invoice->totalIdr())->toBe(190_000)
        ->and($invoice->number)->toStartWith('INV-');

    Mail::assertQueued(InvoiceIssuedMail::class);

    $this->travelTo('2026-06-20 09:00:00');

    Livewire::test(SuperListInvoices::class)
        ->callTableAction('markPaid', $invoice, data: [
            'manual_note' => 'Transfer Mandiri',
        ])
        ->assertHasNoTableActionErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($tenant->fresh()->subscription_ends_at->toDateString())->toBe('2026-07-30');

    actingAsTenantUser(RoleName::AdminTenant, $tenant);

    Livewire::test(AppListInvoices::class)
        ->assertCanSeeTableRecords([$invoice])
        ->assertCanNotSeeTableRecords([$foreignInvoice]);

    app()->instance('redirect', new Redirector(app('url')));

    $this->get('/bimbel-bayar/admin/invoices')
        ->assertOk()
        ->assertSee($invoice->number)
        ->assertSee('Unduh PDF')
        ->assertDontSee('Tandai lunas manual')
        ->assertDontSee('INV-2026-0099');

    $this->get('/bimbel-bayar/admin/invoices/create')->assertNotFound();
    $this->get('/bimbel-lain/admin/invoices')->assertForbidden();

    $this->flushSession();
    app()->instance('redirect', new Redirector(app('url')));
    $this->actingAs($freeAdmin);

    expect($freeAdmin->can('viewAny', Invoice::class))->toBeFalse();

    $this->get('/bebas-biaya/admin/invoices')->assertForbidden();
});
