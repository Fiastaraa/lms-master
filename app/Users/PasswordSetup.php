<?php

namespace App\Users;

enum PasswordSetup: string
{
    case Set = 'set';
    case Generate = 'generate';
    case Invite = 'invite';

    public function label(): string
    {
        return match ($this) {
            self::Set => 'Tentukan sendiri',
            self::Generate => 'Buat acak dan tampilkan sekali',
            self::Invite => 'Kirim undangan email',
        };
    }
}
