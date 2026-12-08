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

    public function isStaff(): bool
    {
        return match ($this) {
            self::AdminTenant, self::Kurikulum, self::Guru, self::Mentor => true,
            self::SuperAdmin, self::Siswa => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function staffValues(): array
    {
        $values = [];

        foreach (self::cases() as $role) {
            if ($role->isStaff()) {
                $values[] = $role->value;
            }
        }

        return $values;
    }
}
