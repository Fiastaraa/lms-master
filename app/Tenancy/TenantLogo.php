<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Logo tenant disimpan di disk public, di bawah folder bimbel itu sendiri.
 * Path di luar folder itu ditolak supaya satu bimbel tidak bisa memakai
 * atau menghapus file bimbel lain.
 */
final class TenantLogo
{
    public static function disk(): string
    {
        return (string) config('lms.uploads.logo_disk');
    }

    public static function root(): string
    {
        return trim((string) config('lms.uploads.logo_directory'), '/');
    }

    public static function directory(Tenant $tenant): string
    {
        return self::root().'/'.$tenant->getKey();
    }

    public static function pendingDirectory(): string
    {
        return self::root().'/pending';
    }

    public static function isOwned(Tenant $tenant, mixed $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        $normalized = self::normalize($path);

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

        if (! self::isOwned($tenant, $path)) {
            throw ValidationException::withMessages([
                'logo_path' => 'Logo harus file milik bimbel ini.',
            ]);
        }

        return self::normalize((string) $path);
    }

    /**
     * Pindahkan unggahan yang terjadi sebelum id tenant ada.
     * Mengembalikan null bila path bukan milik tenant dan bukan unggahan pending.
     */
    public static function relocate(Tenant $tenant, string $path): ?string
    {
        if (self::isOwned($tenant, $path)) {
            return self::normalize($path);
        }

        $normalized = self::normalize($path);
        $pending = self::pendingDirectory().'/';

        if ($normalized === null || ! str_starts_with($normalized, $pending)) {
            return null;
        }

        $target = self::directory($tenant).'/'.basename($normalized);
        $disk = Storage::disk(self::disk());

        if (! $disk->exists($normalized)) {
            return null;
        }

        $disk->makeDirectory(self::directory($tenant));
        $disk->move($normalized, $target);

        return $target;
    }

    public static function normalize(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));

        if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/')) {
            return null;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                return null;
            }

            $segments[] = $segment;
        }

        return $segments === [] ? null : implode('/', $segments);
    }
}
