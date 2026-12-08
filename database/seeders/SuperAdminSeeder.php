<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => config('lms.super_admin.email')],
            [
                'tenant_id' => null,
                'name' => config('lms.super_admin.name'),
                'username' => null,
                'password' => config('lms.super_admin.password'),
                'is_active' => true,
            ],
        );
    }
}
