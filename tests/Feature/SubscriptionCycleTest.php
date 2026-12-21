<?php

use App\Authorization\RoleName;
use App\Billing\MarkInvoicePaid;
use App\Billing\SubscriptionCycle;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\SubscriptionReminder;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionReminderNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    Notification::fake();
});

it('issues an invoice inside the seven day window, keeps grace open, and reminds without billing freepass', function () {
    $plan = Plan::factory()->create([
        'price_idr' => 200_000,
        'addon_price_idr' => 25_000,
    ]);

    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel Tenggang',
        'slug' => 'bimbel-tenggang',
        'plan_id' => $plan->id,
        'online_class_addon' => true,
        'subscription_ends_at' => '2026-06-08',
    ]);

    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'admin-tenggang@ktn.test',
        'password' => 'password',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);

    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'siswa_tenggang',
        'password' => 'password',
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    $freepass = Tenant::factory()->freepass()->create(['slug' => 'bebas-siklus']);
    $freepass->forceFill([
        'subscription_ends_at' => '2026-06-08',
        'grace_ends_at' => null,
    ])->saveQuietly();

    $this->travelTo('2026-05-31');
    expect(app(SubscriptionCycle::class)->run()['issued'])->toBe(0)
        ->and(Invoice::query()->count())->toBe(0);

    $this->travelTo('2026-06-01');
    $first = app(SubscriptionCycle::class)->run();
    $second = app(SubscriptionCycle::class)->run();

    $invoice = Invoice::query()->where('tenant_id', $tenant->id)->first();

    expect($first['issued'])->toBe(1)
        ->and($second['issued'])->toBe(0)
        ->and($invoice)->not->toBeNull()
        ->and($invoice->amount_idr)->toBe(200_000)
        ->and($invoice->addon_amount_idr)->toBe(25_000)
        ->and(Invoice::query()->where('tenant_id', $freepass->id)->exists())->toBeFalse()
        ->and($tenant->fresh()->grace_ends_at)->toBeNull();

    $this->travelTo('2026-06-09');
    $started = app(SubscriptionCycle::class)->run();
    $tenant->refresh();

    expect($started['reminded'])->toBe(1)
        ->and($tenant->grace_ends_at->toDateString())->toBe('2026-09-08')
        ->and(SubscriptionReminder::query()->where('kind', 'grace_started')->count())->toBe(1);

    app(SubscriptionCycle::class)->run();

    expect(SubscriptionReminder::query()->where('kind', 'grace_started')->count())->toBe(1);

    Notification::assertSentTo($admin, SubscriptionReminderNotification::class);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'siswa_tenggang',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $tenant));

    $this->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee('Akses tetap penuh sampai 08-09-2026');

    auth()->logout();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'admin-tenggang@ktn.test',
        'password' => 'password',
    ])->assertRedirect();

    $this->get('/bimbel-tenggang/admin')
        ->assertOk()
        ->assertSee('Akses tetap penuh sampai 08-09-2026');

    auth()->logout();

    $this->travelTo('2026-08-09');
    app(SubscriptionCycle::class)->run();
    expect(SubscriptionReminder::query()->where('kind', 'grace_h30')->count())->toBe(1);

    $this->travelTo('2026-09-07');
    app(SubscriptionCycle::class)->run();
    expect(SubscriptionReminder::query()->where('kind', 'grace_h1')->count())->toBe(1);

    app(MarkInvoicePaid::class)->mark($invoice->fresh(), 'Bayar saat tenggang');
    $tenant->refresh();

    expect($tenant->subscription_ends_at->toDateString())->toBe($invoice->fresh()->period_end->toDateString())
        ->and($tenant->grace_ends_at->toDateString())->toBe(
            $invoice->fresh()->period_end->copy()->addMonthsNoOverflow(3)->toDateString()
        );

    $blocked = Tenant::factory()->create([
        'slug' => 'bimbel-blokir',
        'plan_id' => $plan->id,
        'subscription_ends_at' => '2026-06-01',
        'grace_ends_at' => '2026-09-01',
    ]);
    User::factory()->student()->create([
        'tenant_id' => $blocked->id,
        'username' => 'siswa_blokir',
        'password' => 'password',
    ])->assignTenantRole(RoleName::Siswa);
    User::factory()->create([
        'tenant_id' => $blocked->id,
        'email' => 'admin-blokir@ktn.test',
        'password' => 'password',
    ])->assignTenantRole(RoleName::AdminTenant);

    $this->travelTo('2026-09-02');

    $this->post(route('tenant.login.store', $blocked), [
        'login' => 'siswa_blokir',
        'password' => 'password',
    ])->assertSessionHasErrors('login');
    $this->assertGuest();

    $this->post(route('tenant.login.store', $blocked), [
        'login' => 'admin-blokir@ktn.test',
        'password' => 'password',
    ])->assertSessionHasErrors('login');
    $this->assertGuest();

    $this->get(route('tenant.home', $freepass))->assertRedirect();
});

it('schedules the subscription cycle once a day', function () {
    Artisan::call('schedule:list');
    $output = Artisan::output();

    expect($output)->toContain('subscription:cycle')
        ->and($output)->toContain('0 1 * * *');
});
