<?php

namespace App\Auth;

class LoginMessages
{
    public const INVALID = 'Username, email, atau kata sandi salah.';

    public const INACTIVE_USER = 'Akun ini nonaktif. Hubungi admin tenant.';

    public const INACTIVE_PLATFORM_USER = 'Akun ini nonaktif.';

    public const INACTIVE_TENANT = 'Tenant ini nonaktif. Semua akun tidak bisa masuk.';

    public const GRACE_EXPIRED = 'Masa tenggang langganan sudah berakhir. Akses diblokir sampai langganan diperpanjang.';

    public const NO_PANEL = 'Akun ini tidak punya akses ke panel platform.';

    public const NO_EMAIL = 'Akun ini tidak memiliki email. Hubungi admin tenant untuk mengatur ulang kata sandi.';

    public const RESET_SENT = 'Jika akun memiliki email, tautan untuk mengatur ulang kata sandi sudah dikirim. Jika tidak, hubungi admin tenant.';

    public const RESET_INVALID = 'Tautan reset tidak berlaku atau sudah kedaluwarsa.';

    public const RESET_OK = 'Kata sandi sudah diperbarui. Silakan masuk.';

    public static function throttled(int $seconds): string
    {
        return "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.";
    }
}
