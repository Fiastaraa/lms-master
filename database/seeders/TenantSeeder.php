<?php

namespace Database\Seeders;

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $plan = Plan::query()->where('name', 'FreePass')->firstOrFail();

        Tenant::query()->firstOrCreate(
            ['slug' => 'bimbel-ktn'],
            [
                'name' => 'Bimbel KTN',
                'logo_path' => null,
                'primary_color' => '#1D4ED8',
                'secondary_color' => '#0EA5E9',
                'status' => TenantStatus::Active,
                'plan_id' => $plan->id,
                'is_freepass' => true,
                'subscription_ends_at' => null,
                'grace_ends_at' => null,
                'online_class_addon' => false,
            ],
        );
    }
}
