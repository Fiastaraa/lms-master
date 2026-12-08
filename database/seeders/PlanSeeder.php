<?php

namespace Database\Seeders;

use App\Enums\PlanInterval;
use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        // Angka di bawah placeholder. Super admin menggantinya lewat panel (issue #4).
        // firstOrCreate supaya seed ulang tidak menimpa harga yang sudah diubah.
        Plan::query()->firstOrCreate(
            ['name' => 'Paket Bulanan'],
            [
                'interval' => PlanInterval::Monthly,
                'price_idr' => 150_000,
                'yearly_discount_percent' => 0,
                'student_limit' => 500,
                'storage_quota_mb' => 5120,
                'max_upload_mb' => 20,
                'has_online_class_addon' => false,
                'addon_price_idr' => 0,
                'is_freepass' => false,
                'is_active' => true,
            ],
        );

        Plan::query()->firstOrCreate(
            ['name' => 'Paket Tahunan'],
            [
                'interval' => PlanInterval::Yearly,
                'price_idr' => 1_440_000,
                'yearly_discount_percent' => 20,
                'student_limit' => 500,
                'storage_quota_mb' => 5120,
                'max_upload_mb' => 20,
                'has_online_class_addon' => false,
                'addon_price_idr' => 0,
                'is_freepass' => false,
                'is_active' => true,
            ],
        );

        Plan::query()->firstOrCreate(
            ['name' => 'FreePass'],
            [
                'interval' => PlanInterval::Monthly,
                'price_idr' => 0,
                'yearly_discount_percent' => 0,
                'student_limit' => 500,
                'storage_quota_mb' => 5120,
                'max_upload_mb' => 20,
                'has_online_class_addon' => false,
                'addon_price_idr' => 0,
                'is_freepass' => true,
                'is_active' => true,
            ],
        );
    }
}
