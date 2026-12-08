<?php

namespace Database\Seeders;

use App\Authorization\AccessMatrix;
use App\Authorization\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Role global (tenant_id null) supaya satu definisi dipakai semua tenant.
        // Penugasan ke user yang membawa tenant, lewat pivot.
        setPermissionsTeamId(null);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findOrCreate($roleName->value, 'web');
            $role->syncPermissions(AccessMatrix::for($roleName));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
