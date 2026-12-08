<?php

namespace App\Materials;

final class PhpUploadLimit
{
    public static function maxBytes(): int
    {
        $limits = array_filter([
            self::iniToBytes((string) ini_get('upload_max_filesize')),
            self::iniToBytes((string) ini_get('post_max_size')),
        ], fn (int $bytes): bool => $bytes > 0);

        return $limits === [] ? PHP_INT_MAX : min($limits);
    }

    public static function iniToBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '0') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    public static function rejectedMessage(): string
    {
        $upload = ini_get('upload_max_filesize') ?: 'tidak diketahui';
        $post = ini_get('post_max_size') ?: 'tidak diketahui';

        return "Server menolak berkas karena batas PHP (upload_max_filesize {$upload}, post_max_size {$post}). Naikkan kedua nilai itu di pengaturan PHP hosting, minimal sebesar batas unggah paket, lalu coba lagi.";
    }

    public static function messageFor(int $uploadError): ?string
    {
        if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return self::rejectedMessage();
        }

        return null;
    }
}
