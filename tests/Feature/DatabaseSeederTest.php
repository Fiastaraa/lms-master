<?php

use App\Auth\PermissionTeam;
use App\Enums\PlanInterval;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('stores plan quota defaults when optional columns are omitted', function () {
    $plan = Plan::query()->create([
        'name' => 'Plan Minimal',
        'interval' => PlanInterval::Monthly,
    ]);

    $plan->refresh();

    expect($plan->price_idr)->toBe(0)
        ->and($plan->student_limit)->toBe(500)
        ->and($plan->storage_quota_mb)->toBe(5120)
        ->and($plan->max_upload_mb)->toBe(20)
        ->and($plan->yearly_discount_percent)->toEqual('0.00')
        ->and($plan->is_freepass)->toBeFalse()
        ->and($plan->is_active)->toBeTrue()
        ->and($plan->has_online_class_addon)->toBeFalse();
});

it('seeds monthly, yearly, and freepass plans plus bimbel ktn', function () {
    $this->seed();

    $monthly = Plan::query()->where('name', 'Paket Bulanan')->first();
    $yearly = Plan::query()->where('name', 'Paket Tahunan')->first();
    $freepass = Plan::query()->where('name', 'FreePass')->first();
    $tenant = Tenant::query()->where('slug', 'bimbel-ktn')->first();
    $admin = User::query()->where('email', 'admin@lms-master.test')->first();

    expect($monthly)->not->toBeNull()
        ->and($monthly->interval)->toBe(PlanInterval::Monthly)
        ->and($monthly->price_idr)->toBe(150_000)
        ->and($monthly->student_limit)->toBe(500)
        ->and($monthly->storage_quota_mb)->toBe(5120)
        ->and($monthly->max_upload_mb)->toBe(20)
        ->and($monthly->is_freepass)->toBeFalse()
        ->and($yearly)->not->toBeNull()
        ->and($yearly->interval)->toBe(PlanInterval::Yearly)
        ->and($yearly->price_idr)->toBe(1_440_000)
        ->and($yearly->yearly_discount_percent)->toEqual('20.00')
        ->and($freepass)->not->toBeNull()
        ->and($freepass->is_freepass)->toBeTrue()
        ->and($freepass->price_idr)->toBe(0)
        ->and($tenant)->not->toBeNull()
        ->and($tenant->name)->toBe('Bimbel KTN')
        ->and($tenant->is_freepass)->toBeTrue()
        ->and($tenant->status)->toBe(TenantStatus::Active)
        ->and($tenant->plan_id)->toBe($freepass->id)
        ->and($tenant->subscription_ends_at)->toBeNull()
        ->and($tenant->grace_ends_at)->toBeNull()
        ->and($tenant->primary_color)->toBe('#1D4ED8')
        ->and($tenant->secondary_color)->toBe('#0EA5E9')
        ->and($admin)->not->toBeNull()
        ->and($admin->tenant_id)->toBeNull()
        ->and($admin->is_active)->toBeTrue()
        ->and(Hash::check('password', $admin->password))->toBeTrue();

    setPermissionsTeamId(PermissionTeam::PLATFORM);

    expect($admin->fresh()->hasRole('super_admin'))->toBeTrue();
});

it('does not reset an existing super admin password when seeded again', function () {
    $this->seed();

    $admin = User::query()->where('email', 'admin@lms-master.test')->firstOrFail();
    $admin->update(['password' => 'diganti-owner']);

    $this->seed();

    expect(Hash::check('diganti-owner', $admin->fresh()->password))->toBeTrue();
});
