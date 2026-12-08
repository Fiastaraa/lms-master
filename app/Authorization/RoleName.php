<?php

namespace App\Authorization;

enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case AdminTenant = 'admin_tenant';
    case Kurikulum = 'kurikulum';
    case Guru = 'guru';
    case Mentor = 'mentor';
    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::AdminTenant => 'Admin Tenant',
            self::Kurikulum => 'Kurikulum',
            self::Guru => 'Guru',
            self::Mentor => 'Mentor',
            self::Siswa => 'Siswa',
        };
    }
}
