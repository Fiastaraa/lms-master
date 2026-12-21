<?php

namespace App\Auth;

class LoginMessages
{
    public const INVALID = 'Username, email, atau kata sandi salah.';

    public const INACTIVE_USER = 'Akun ini nonaktif. Hubungi admin tenant.';

    public const INACTIVE_PLATFORM_USER = 'Akun ini nonaktif.';

    public const INACTIVE_TENANT = 'Tenant ini nonaktif. Semua akun tidak bisa masuk.';

    public const GRACE_EXPIRED = 'Masa tenggang langganan sudah berakhir. Akses diblokir penuh. Hubungi pemilik platform untuk memperpanjang langganan.';

    public const NO_PANEL = 'Akun ini tidak punya akses ke panel platform.';

    public const RESET_SENT = 'Kalau akunmu punya email, link reset sudah dikirim. Kalau tidak, hubungi admin bimbelmu.';

    public const RESET_INVALID = 'Tautan reset tidak berlaku atau sudah kedaluwarsa.';

    public const RESET_OK = 'Kata sandi sudah diperbarui. Silakan masuk.';

    public static function throttled(int $seconds): string
    {
        return "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.";
    }
}
