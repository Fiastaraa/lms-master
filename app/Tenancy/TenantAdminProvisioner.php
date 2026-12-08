<?php

namespace App\Tenancy;

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantAdminProvisioner
{
    public function provision(Tenant $tenant, string $name, string $email): User
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));

        if ($name === '' || $email === '') {
            throw ValidationException::withMessages([
                'admin_email' => 'Nama dan email admin tenant wajib diisi.',
            ]);
        }

        if ($tenant->primaryAdmin() instanceof User) {
            throw ValidationException::withMessages([
                'admin_email' => 'Tenant ini sudah punya admin tenant.',
            ]);
        }

        $emailTaken = User::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('email', $email)
            ->exists();

        if ($emailTaken) {
            throw ValidationException::withMessages([
                'admin_email' => 'Email ini sudah dipakai di tenant tersebut.',
            ]);
        }

        $user = User::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'username' => null,
            'email' => $email,
            'password' => Str::password(40),
            'is_active' => true,
        ]);

        $previousTeam = getPermissionsTeamId();

        try {
            $user->assignTenantRole(RoleName::AdminTenant);
        } finally {
            setPermissionsTeamId($previousTeam);
            auth()->user()?->unsetRelation('roles');
            auth()->user()?->unsetRelation('permissions');
        }

        $token = Password::broker()->createToken($user);
        $user->notify(new SetPasswordNotification($token));

        return $user;
    }
}
