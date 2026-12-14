<?php

namespace App\Support;

/**
 * Mengelola palet warna branding tenant serta fallback aman bila warna kosong atau kontrasnya rendah.
 */
final class BrandPalette
{
    public const DEFAULT_PRIMARY = '#1D4ED8';

    public const DEFAULT_SECONDARY = '#0EA5E9';

    public const MIN_PRIMARY_CONTRAST = 3.5;

    public const MIN_SECONDARY_CONTRAST = 2.0;

    public static function isValidHex(mixed $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9A-Fa-f]{6}$/', trim($hex)) === 1;
    }

    public static function contrastOnWhite(string $hex): float
    {
        $clean = ltrim(trim($hex), '#');
        $r = self::linearChannel(hexdec(substr($clean, 0, 2)) / 255);
        $g = self::linearChannel(hexdec(substr($clean, 2, 2)) / 255);
        $b = self::linearChannel(hexdec(substr($clean, 4, 2)) / 255);

        $luminance = (0.2126 * $r) + (0.7152 * $g) + (0.0722 * $b);

        return 1.05 / ($luminance + 0.05);
    }

    public static function isLowContrast(mixed $hex, string $which = 'primary'): bool
    {
        if (! self::isValidHex($hex)) {
            return false;
        }

        $threshold = $which === 'secondary'
            ? self::MIN_SECONDARY_CONTRAST
            : self::MIN_PRIMARY_CONTRAST;

        return self::contrastOnWhite((string) $hex) < $threshold;
    }

    public static function resolve(mixed $hex, string $which = 'primary'): string
    {
        $default = $which === 'secondary' ? self::DEFAULT_SECONDARY : self::DEFAULT_PRIMARY;

        if (! self::isValidHex($hex)) {
            return $default;
        }

        $trimmed = trim((string) $hex);

        if (self::isLowContrast($trimmed, $which)) {
            return $default;
        }

        return $trimmed;
    }

    private static function linearChannel(float $channel): float
    {
        return $channel <= 0.03928
            ? $channel / 12.92
            : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
