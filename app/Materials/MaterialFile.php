<?php

namespace App\Materials;

use App\Models\Tenant;
use App\Tenancy\TenantLogo;
use Illuminate\Support\Facades\Storage;

final class MaterialFile
{
    public static function disk(): string
    {
        return (string) config('lms.uploads.pdf_disk');
    }

    public static function root(): string
    {
        return trim((string) config('lms.uploads.pdf_directory'), '/');
    }

    public static function directory(Tenant $tenant): string
    {
        return self::root().'/'.$tenant->getKey();
    }

    public static function isOwned(Tenant $tenant, mixed $path): bool
    {
        if (! is_string($path) || $path === '' || ! $tenant->exists) {
            return false;
        }

        $normalized = TenantLogo::normalize($path);

        return $normalized !== null && str_starts_with($normalized, self::directory($tenant).'/');
    }

    public static function deleteIfOwned(Tenant $tenant, mixed $path): void
    {
        if (! self::isOwned($tenant, $path)) {
            return;
        }

        $normalized = TenantLogo::normalize((string) $path);

        if ($normalized !== null) {
            Storage::disk(self::disk())->delete($normalized);
        }
    }

    public static function size(mixed $path): int
    {
        if (! is_string($path) || $path === '') {
            return 0;
        }

        $normalized = TenantLogo::normalize($path);

        if ($normalized === null || ! Storage::disk(self::disk())->exists($normalized)) {
            return 0;
        }

        return (int) Storage::disk(self::disk())->size($normalized);
    }

    public static function downloadName(string $original): string
    {
        $name = basename(str_replace('\\', '/', $original));
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '', $name) ?? '';
        $name = trim($name);

        if ($name === '' || ! str_ends_with(strtolower($name), '.pdf')) {
            $name = ($name === '' ? 'materi' : $name).'.pdf';
        }

        return mb_substr($name, 0, 180);
    }
}
