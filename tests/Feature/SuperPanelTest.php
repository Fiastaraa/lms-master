<?php

use App\Auth\LoginMessages;
use App\Authorization\RoleName;
use App\Billing\InvoiceSchedule;
use App\Enums\PlanInterval;
use App\Enums\TenantStatus;
use App\Filament\Super\Resources\PlanResource\Pages\CreatePlan;
use App\Filament\Super\Resources\PlanResource\Pages\EditPlan;
use App\Filament\Super\Resources\TenantResource\Pages\CreateTenant;
use App\Filament\Super\Resources\TenantResource\Pages\EditTenant;
use App\Filament\Super\Resources\TenantResource\Pages\ListTenants;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use App\Support\TenantDestination;
use App\Tenancy\TenantAdminProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    $this->admin = User::factory()->superAdmin()->create();
    actingAsSuperAdmin($this->admin);
});

it('sends tenant staff and students to the super login instead of mixing sessions', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);

    foreach ([RoleName::AdminTenant, RoleName::Kurikulum, RoleName::Guru, RoleName::Mentor, RoleName::Siswa] as $role) {
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'email' => $role->value.'@ktn.test',
        ]);
        $user->assignTenantRole($role);

        $this->flushSession();
        $this->actingAsGuest('super');
        auth()->shouldUse('web');
        $this->actingAs($user, 'web')->get('/super')->assertRedirect('/super/login');
        $this->actingAs($user, 'web')->get('/super/tenants')->assertRedirect('/super/login');
        $this->actingAs($user, 'web')->get('/super/login')->assertOk()->assertSee('Masuk');
    }
});

it('lets a super admin change plan price and quota without a code change', function () {
    $plan = Plan::factory()->create([
        'name' => 'Paket Uji',
        'interval' => PlanInterval::Monthly,
        'price_idr' => 100_000,
        'yearly_discount_percent' => 0,
        'student_limit' => 100,
        'storage_quota_mb' => 1024,
        'max_upload_mb' => 10,
        'has_online_class_addon' => false,
        'addon_price_idr' => 0,
        'is_freepass' => false,
        'is_active' => true,
    ]);

    Livewire::test(EditPlan::class, ['record' => $plan->id])
        ->fillForm([
            'name' => 'Paket Uji',
            'interval' => PlanInterval::Yearly->value,
            'price_idr' => 250_000,
            'yearly_discount_percent' => 15,
            'student_limit' => 800,
            'storage_quota_mb' => 10240,
            'max_upload_mb' => 25,
            'has_online_class_addon' => true,
            'addon_price_idr' => 50_000,
            'is_freepass' => false,
            'is_active' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $plan->refresh();

    expect($plan->price_idr)->toBe(250_000)
        ->and($plan->student_limit)->toBe(800)
        ->and($plan->storage_quota_mb)->toBe(10240)
        ->and($plan->max_upload_mb)->toBe(25)
        ->and($plan->interval)->toBe(PlanInterval::Yearly)
        ->and($plan->yearly_discount_percent)->toEqual('15.00')
        ->and($plan->has_online_class_addon)->toBeTrue()
        ->and($plan->addon_price_idr)->toBe(50_000);
});

it('creates a plan and refuses an inactive plan for a new tenant', function () {
    Livewire::test(CreatePlan::class)
        ->fillForm([
            'name' => 'Paket Baru',
            'interval' => PlanInterval::Monthly->value,
            'price_idr' => 175_000,
            'yearly_discount_percent' => 0,
            'student_limit' => 300,
            'storage_quota_mb' => 2048,
            'max_upload_mb' => 15,
            'has_online_class_addon' => false,
            'addon_price_idr' => 0,
            'is_freepass' => false,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $plan = Plan::query()->where('name', 'Paket Baru')->firstOrFail();

    Livewire::test(EditPlan::class, ['record' => $plan->id])
        ->fillForm([
            'name' => 'Paket Baru',
            'interval' => PlanInterval::Monthly->value,
            'price_idr' => 175_000,
            'yearly_discount_percent' => 0,
            'student_limit' => 300,
            'storage_quota_mb' => 2048,
            'max_upload_mb' => 15,
            'has_online_class_addon' => false,
            'addon_price_idr' => 0,
            'is_freepass' => false,
            'is_active' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $existing = Tenant::factory()->create(['plan_id' => $plan->id]);

    Livewire::test(EditTenant::class, ['record' => $existing->getRouteKey()])
        ->fillForm([
            'name' => $existing->name,
            'slug' => $existing->slug,
            'status' => TenantStatus::Active->value,
            'plan_id' => $plan->id,
            'is_freepass' => false,
            'online_class_addon' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($existing->fresh()->plan_id)->toBe($plan->id);

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Tenant Ditolak',
            'slug' => 'tenant-ditolak',
            'status' => TenantStatus::Active->value,
            'plan_id' => $plan->id,
            'is_freepass' => false,
            'admin_name' => 'Admin',
            'admin_email' => 'admin.ditolak@ktn.test',
        ])
        ->call('create')
        ->assertHasFormErrors(['plan_id']);

    expect(Tenant::query()->where('slug', 'tenant-ditolak')->exists())->toBeFalse();
});

it('creates a tenant and its first admin, and emails a set-password link', function () {
    Notification::fake();
    Storage::fake('public');

    $plan = Plan::factory()->create(['is_active' => true, 'is_freepass' => false]);

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Bimbel Baru',
            'slug' => 'bimbel-baru',
            'status' => TenantStatus::Active->value,
            'plan_id' => $plan->id,
            'is_freepass' => false,
            'online_class_addon' => false,
            'subscription_ends_at' => now()->addMonth()->toDateString(),
            'primary_color' => '#112233',
            'secondary_color' => '#445566',
            'logo_path' => UploadedFile::fake()->image('logo.png', 64, 64),
            'admin_name' => 'Admin Baru',
            'admin_email' => 'Admin.Baru@ktn.test',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('slug', 'bimbel-baru')->firstOrFail();
    $adminUser = User::query()->withoutGlobalScope('tenant')->where('email', 'admin.baru@ktn.test')->firstOrFail();

    expect($tenant->primary_color)->toBe('#112233')
        ->and($tenant->secondary_color)->toBe('#445566')
        ->and($tenant->logo_path)->not->toBeNull()
        ->and($adminUser->tenant_id)->toBe($tenant->id)
        ->and($adminUser->name)->toBe('Admin Baru');

    Storage::disk('public')->assertExists($tenant->logo_path);

    setPermissionsTeamId($tenant->id);
    expect($adminUser->fresh()->hasRole(RoleName::AdminTenant->value))->toBeTrue();

    Notification::assertSentTo($adminUser, SetPasswordNotification::class, function (SetPasswordNotification $notification) use ($adminUser, $tenant): bool {
        $mail = $notification->toMail($adminUser);

        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($mail->subject)->toBe('Atur kata sandi admin tenant')
            ->and($mail->actionUrl)->toContain('/'.$tenant->slug.'/reset-password/')
            ->and($mail->actionUrl)->toContain('email=admin.baru%40ktn.test')
            ->and($mail->introLines[0])->not->toContain('permintaan reset kata sandi');

        $this->get($mail->actionUrl)->assertOk()->assertSee('Kata sandi baru');

        $this->post(route('tenant.password.update', $tenant), [
            'token' => $notification->token,
            'email' => 'Admin.Baru@ktn.test',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect(route('tenant.login', $tenant))
            ->assertSessionHas('status', LoginMessages::RESET_OK);

        return true;
    });

    expect(Hash::check('password-baru', $adminUser->fresh()->password))->toBeTrue();

    $this->post(route('tenant.login.store', $tenant), [
        'login' => 'admin.baru@ktn.test',
        'password' => 'password-baru',
    ])->assertRedirect(app(TenantDestination::class)->panelUrl($tenant));
});

it('queues the set-password notification on the database connection', function () {
    config(['queue.default' => 'database']);

    $tenant = Tenant::factory()->create();
    app(TenantAdminProvisioner::class)->provision($tenant, 'Admin Antrean', 'antrean@ktn.test');

    $payload = (string) DB::table('jobs')->value('payload');

    expect(DB::table('jobs')->count())->toBe(1)
        ->and($payload)->toContain('SetPasswordNotification');
});

it('clears blocking dates for freepass and keeps that tenant off the invoice schedule', function () {
    $paidPlan = Plan::factory()->create(['is_freepass' => false, 'is_active' => true]);
    $freepassPlan = Plan::factory()->freepass()->create(['is_active' => true]);

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Tenant Lolos',
            'slug' => 'tenant-lolos',
            'status' => TenantStatus::Active->value,
            'plan_id' => $paidPlan->id,
            'is_freepass' => true,
            'subscription_ends_at' => now()->addYear()->toDateString(),
            'grace_ends_at' => now()->addMonths(3)->toDateString(),
            'admin_name' => 'Admin Lolos',
            'admin_email' => 'lolos@ktn.test',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $freepass = Tenant::query()->where('slug', 'tenant-lolos')->firstOrFail();

    expect($freepass->is_freepass)->toBeTrue()
        ->and($freepass->subscription_ends_at)->toBeNull()
        ->and($freepass->grace_ends_at)->toBeNull()
        ->and(app(InvoiceSchedule::class)->shouldSchedule($freepass))->toBeFalse()
        ->and(app(InvoiceSchedule::class)->dueTenants()->contains('id', $freepass->id))->toBeFalse();

    $fromPlan = Tenant::factory()->create([
        'plan_id' => $freepassPlan->id,
        'is_freepass' => false,
        'subscription_ends_at' => now()->addMonth(),
        'grace_ends_at' => now()->addMonths(4),
    ]);

    expect($fromPlan->is_freepass)->toBeTrue()
        ->and($fromPlan->subscription_ends_at)->toBeNull()
        ->and(app(InvoiceSchedule::class)->shouldSchedule($fromPlan))->toBeFalse();

    $billable = Tenant::factory()->create([
        'plan_id' => $paidPlan->id,
        'is_freepass' => false,
        'status' => TenantStatus::Active,
    ]);
    $inactive = Tenant::factory()->inactive()->create([
        'plan_id' => $paidPlan->id,
        'is_freepass' => false,
    ]);

    $dueIds = app(InvoiceSchedule::class)->dueTenants()->pluck('id');

    expect(app(InvoiceSchedule::class)->shouldSchedule($billable))->toBeTrue()
        ->and($dueIds)->toContain($billable->id)
        ->and($dueIds)->not->toContain($inactive->id)
        ->and($dueIds)->not->toContain($freepass->id)
        ->and($dueIds)->not->toContain($fromPlan->id);
});

it('activates and deactivates a tenant from the list', function () {
    $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);

    Livewire::test(ListTenants::class)
        ->callTableAction('deactivate', $tenant);

    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::Inactive);

    Livewire::test(ListTenants::class)
        ->callTableAction('activate', $tenant);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active);
});

it('invites the first admin when the tenant does not have one yet', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create();

    Livewire::test(ListTenants::class)
        ->callTableAction('inviteAdmin', $tenant, data: [
            'admin_name' => 'Siti Admin',
            'admin_email' => 'siti@ktn.test',
        ]);

    $adminUser = User::query()->withoutGlobalScope('tenant')->where('email', 'siti@ktn.test')->firstOrFail();

    expect($adminUser->tenant_id)->toBe($tenant->id);
    Notification::assertSentTo($adminUser, SetPasswordNotification::class);
});

it('rejects a reserved slug', function () {
    $plan = Plan::factory()->create(['is_active' => true]);

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Super',
            'slug' => 'super',
            'status' => TenantStatus::Active->value,
            'plan_id' => $plan->id,
            'is_freepass' => false,
            'admin_name' => 'Admin',
            'admin_email' => 'super.slug@ktn.test',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('deletes a tenant together with its users and keeps a plan that is still in use', function () {
    $plan = Plan::factory()->create();
    $tenant = Tenant::factory()->create(['plan_id' => $plan->id]);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'hapus@ktn.test']);

    expect(fn () => $plan->delete())->toThrow(ValidationException::class);
    expect(Plan::query()->find($plan->id))->not->toBeNull();

    $tenant->delete();

    expect(Tenant::query()->find($tenant->id))->toBeNull()
        ->and(User::query()->withoutGlobalScope('tenant')->find($user->id))->toBeNull();

    $unused = Plan::factory()->create();
    $unused->delete();

    expect(Plan::query()->find($unused->id))->toBeNull();
});
