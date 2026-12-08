<?php

namespace Database\Seeders;

use App\Authorization\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);

        $admin = User::query()->firstOrCreate(
            [
                'email' => config('lms.super_admin.email'),
                'tenant_id' => null,
            ],
            [
                'tenant_id' => null,
                'name' => config('lms.super_admin.name'),
                'username' => null,
                'password' => config('lms.super_admin.password'),
                'is_active' => true,
            ],
        );

        $admin->assignTenantRole(RoleName::SuperAdmin);
    }
}
