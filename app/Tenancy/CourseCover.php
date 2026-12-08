<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Cover kursus disimpan di disk public, di folder bimbel itu sendiri,
 * dengan pola yang sama seperti logo.
 */
final class CourseCover
{
    public static function disk(): string
    {
        return (string) config('lms.uploads.cover_disk');
    }

    public static function root(): string
    {
        return trim((string) config('lms.uploads.cover_directory'), '/');
    }

    public static function directory(Tenant $tenant): string
    {
        return self::root().'/'.$tenant->getKey();
    }

    public static function isOwned(Tenant $tenant, mixed $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        $normalized = TenantLogo::normalize($path);

        if ($normalized === null || ! $tenant->exists) {
            return false;
        }

        return str_starts_with($normalized, self::directory($tenant).'/');
    }

    /**
     * Kosong menjadi null. Path di luar folder bimbel ini ditolak.
     */
    public static function ownedPath(Tenant $tenant, mixed $path): ?string
    {
        if (is_array($path)) {
            $path = $path[0] ?? null;
        }

        if ($path === null || $path === '') {
            return null;
        }

        if (! is_string($path) || ! self::isOwned($tenant, $path)) {
            throw ValidationException::withMessages([
                'cover_path' => 'Cover harus file milik bimbel ini.',
            ]);
        }

        return TenantLogo::normalize($path);
    }

    public static function deleteIfOwned(Tenant $tenant, mixed $path): void
    {
        if (! self::isOwned($tenant, $path)) {
            return;
        }

        $normalized = TenantLogo::normalize((string) $path);

        if ($normalized === null) {
            return;
        }

        Storage::disk(self::disk())->delete($normalized);
    }
}
