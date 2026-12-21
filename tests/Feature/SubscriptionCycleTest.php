<?php

use App\Auth\LoginMessages;
use App\Authorization\RoleName;
use App\Billing\SubscriptionNotice;
use App\Enums\SubscriptionReminderKind;
use App\Mail\InvoiceIssuedMail;
use App\Mail\SubscriptionReminderMail;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

function cycleTenant(): array
{
    $plan = Plan::factory()->create([
        'price_idr' => 150_000,
        'addon_price_idr' => 20_000,
        'is_freepass' => false,
        'is_active' => true,
    ]);
    $tenant = Tenant::factory()->create([
        'plan_id' => $plan->id,
        'name' => 'Bimbel Siklus',
        'slug' => 'bimbel-siklus',
        'is_freepass' => false,
        'online_class_addon' => true,
        'subscription_ends_at' => '2026-06-30',
        'grace_ends_at' => null,
    ]);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Admin Siklus',
        'email' => 'admin.siklus@ktn.test',
        'password' => 'password',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Siswa Siklus',
        'username' => 'siswa.siklus',
        'password' => 'password',
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    return [$tenant, $admin, $student];
}

it('registers the daily billing cycle for shared hosting cron', function () {
    Artisan::call('schedule:list');
    $output = Artisan::output();

    expect($output)->toContain('billing:cycle')
        ->and($output)->toContain('0 0 * * *');
});

it('issues one renewal invoice from H-7 and catches up without a second invoice', function () {
    Mail::fake();
    [$tenant] = cycleTenant();

    $this->travelTo('2026-06-22 09:00:00');
    $this->artisan('billing:cycle')->assertSuccessful();

    expect(Invoice::query()->count())->toBe(0)
        ->and($tenant->fresh()->grace_ends_at->toDateString())->toBe('2026-09-30');

    Mail::fake();
    $this->travelTo('2026-06-23 09:00:00');
    $this->artisan('billing:cycle')->assertSuccessful();
    $this->artisan('billing:cycle')->assertSuccessful();

    $invoice = Invoice::query()->where('tenant_id', $tenant->id)->first();

    expect(Invoice::query()->count())->toBe(1)
        ->and($invoice->period_start->toDateString())->toBe('2026-07-01')
        ->and($invoice->period_end->toDateString())->toBe('2026-07-30')
        ->and($invoice->addon_amount_idr)->toBe(20_000)
        ->and($invoice->totalIdr())->toBe(170_000);
    Mail::assertQueued(InvoiceIssuedMail::class, 1);

    $missed = Tenant::factory()->create([
        'plan_id' => $tenant->plan_id,
        'slug' => 'terlewat',
        'is_freepass' => false,
        'online_class_addon' => false,
        'subscription_ends_at' => '2026-06-30',
    ]);
    User::factory()->create([
        'tenant_id' => $missed->id,
        'email' => 'admin.terlewat@ktn.test',
    ])->assignTenantRole(RoleName::AdminTenant);

    $this->travelTo('2026-07-05 09:00:00');
    $this->artisan('billing:cycle')->assertSuccessful();
    $this->artisan('billing:cycle')->assertSuccessful();

    $caughtUp = Invoice::query()->where('tenant_id', $missed->id)->get();

    expect($caughtUp)->toHaveCount(1)
        ->and($caughtUp->first()->period_start->toDateString())->toBe('2026-07-01')
        ->and($caughtUp->first()->addon_amount_idr)->toBe(0)
        ->and(Invoice::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('walks active, grace reminders, and a full block without touching freepass or super admin', function () {
    Mail::fake();
    [$tenant, $admin, $student] = cycleTenant();
    $super = User::factory()->superAdmin()->create();
    $free = Tenant::factory()->freepass()->create(['slug' => 'bebas-siklus', 'name' => 'Bebas Siklus']);
    $free->forceFill([
        'subscription_ends_at' => '2020-01-01',
        'grace_ends_at' => '2020-04-01',
    ])->saveQuietly();
    $freeStudent = User::factory()->student()->create([
        'tenant_id' => $free->id,
        'username' => 'siswa.bebas',
        'password' => 'password',
    ]);
    $freeStudent->assignTenantRole(RoleName::Siswa);
    User::factory()->create([
        'tenant_id' => $free->id,
        'email' => 'admin.bebas@ktn.test',
        'password' => 'password',
    ])->assignTenantRole(RoleName::AdminTenant);

    $banner = 'Masa langganan sudah berakhir. Akses masih penuh selama masa tenggang';

    $this->travelTo('2026-06-30 09:00:00');
    $this->artisan('billing:cycle')->assertSuccessful();

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertDontSee($banner);

    Mail::fake();
    $this->travelTo('2026-07-01 09:00:00');
    $this->artisan('billing:cycle')->assertSuccessful();
    $this->artisan('billing:cycle')->assertSuccessful();

    Mail::assertQueued(SubscriptionReminderMail::class, function (SubscriptionReminderMail $mail): bool {
        return $mail->kind === SubscriptionReminderKind::GraceStarted;
    });
    Mail::assertQueued(SubscriptionReminderMail::class, 1);

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertOk()
        ->assertSee($banner);

    $this->actingAs($admin)
        ->get('/bimbel-siklus/admin')
        ->assertOk()
        ->assertSee($banner);

    foreach ([
        '2026-08-31' => SubscriptionReminderKind::Days30,
        '2026-09-16' => SubscriptionReminderKind::Days14,
        '2026-09-23' => SubscriptionReminderKind::Days7,
        '2026-09-29' => SubscriptionReminderKind::Day1,
    ] as $day => $kind) {
        Mail::fake();
        $this->travelTo($day.' 09:00:00');
        $this->artisan('billing:cycle')->assertSuccessful();
        $this->artisan('billing:cycle')->assertSuccessful();

        Mail::assertQueued(SubscriptionReminderMail::class, fn (SubscriptionReminderMail $mail): bool => $mail->kind === $kind);
        Mail::assertQueued(SubscriptionReminderMail::class, 1);
        Mail::assertNotQueued(InvoiceIssuedMail::class);

        $this->actingAs($student)
            ->get(route('tenant.home', $tenant))
            ->assertOk()
            ->assertSee($banner);
    }

    $this->travelTo('2026-09-30 09:00:00');
    $this->actingAs($admin)->get('/bimbel-siklus/admin')->assertOk()->assertSee($banner);
    expect(app(SubscriptionNotice::class)->isBlocked($tenant->fresh()))->toBeFalse();

    auth()->logout();
    $this->flushSession();

    $this->travelTo('2026-10-01 09:00:00');

    $this->get(route('tenant.login', $tenant))
        ->assertOk()
        ->assertSee(LoginMessages::GRACE_EXPIRED);

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'siswa.siklus',
        'password' => 'password',
    ])->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);
    $this->assertGuest();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'admin.siklus@ktn.test',
        'password' => 'password',
    ])->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);
    $this->assertGuest();

    $this->actingAs($student)
        ->get(route('tenant.home', $tenant))
        ->assertRedirect(route('tenant.login', $tenant))
        ->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);
    $this->assertGuest();

    $this->actingAs($admin)
        ->get('/bimbel-siklus/admin')
        ->assertRedirect(route('tenant.login', $tenant))
        ->assertSessionHasErrors(['login' => LoginMessages::GRACE_EXPIRED]);
    $this->assertGuest();

    $this->actingAs($super)->get('/super')->assertOk();

    Mail::fake();
    $this->artisan('billing:cycle')->assertSuccessful();
    Mail::assertNothingQueued();
    expect(Invoice::query()->where('tenant_id', $free->id)->exists())->toBeFalse();

    $this->post(route('tenant.login.store', $free), [
        'login' => 'siswa.bebas',
        'password' => 'password',
    ])->assertRedirect(route('tenant.home', $free));

    $this->get(route('tenant.home', $free))
        ->assertOk()
        ->assertDontSee($banner);
});

it('follows the billing permissions already listed in the access matrix', function () {
    $plan = Plan::factory()->create(['is_freepass' => false]);
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id, 'is_freepass' => false]);
    $invoice = Invoice::factory()->forTenant($tenant)->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'admin.policy@ktn.test',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);
    $guru = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guru.policy@ktn.test',
    ]);
    $guru->assignTenantRole(RoleName::Guru);
    $super = User::factory()->superAdmin()->create();

    expect($super->can('viewAny', Invoice::class))->toBeTrue()
        ->and($super->can('view', $invoice))->toBeTrue()
        ->and($super->can('create', Invoice::class))->toBeTrue()
        ->and($super->can('update', $invoice))->toBeTrue()
        ->and($super->can('delete', $invoice))->toBeTrue()
        ->and($super->can('markPaid', $invoice))->toBeTrue()
        ->and($super->can('download', $invoice))->toBeTrue()
        ->and($admin->can('view', $invoice))->toBeTrue()
        ->and($admin->can('download', $invoice))->toBeTrue()
        ->and($admin->can('create', Invoice::class))->toBeFalse()
        ->and($admin->can('update', $invoice))->toBeFalse()
        ->and($admin->can('markPaid', $invoice))->toBeFalse()
        ->and($admin->can('delete', $invoice))->toBeFalse()
        ->and($guru->can('viewAny', Invoice::class))->toBeFalse()
        ->and($guru->can('download', $invoice))->toBeFalse();
});
