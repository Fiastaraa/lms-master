<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Format username siswa (keputusan 8 Des 2026).
 *
 * Rule ini menolak huruf besar. Mutator User dan login menormalisasi
 * ke huruf kecil dulu, lalu pola yang sama dicek ulang saat simpan.
 */
class Username implements ValidationRule
{
    public const PATTERN = '/\A[a-z0-9._]{3,30}\z/';

    public const MESSAGE = 'Username hanya boleh huruf kecil, angka, titik, dan garis bawah, dengan panjang 3 sampai 30 karakter.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid($value)) {
            $fail(self::MESSAGE);
        }
    }

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public static function normalizeLogin(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
