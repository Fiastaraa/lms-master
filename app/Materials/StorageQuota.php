<?php

namespace App\Materials;

use App\Enums\MaterialType;
use App\Models\Course;
use App\Models\Material;
use App\Models\Tenant;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantLogo;
use App\Tenancy\TenantQuery;
use Illuminate\Support\Facades\Storage;

class StorageQuota
{
    public function limitBytes(Tenant $tenant): int
    {
        $tenant->loadMissing('plan');
        $megabytes = $tenant->plan?->storage_quota_mb;

        return (int) ($megabytes === null ? 5120 : $megabytes) * 1024 * 1024;
    }

    public function maxUploadBytes(Tenant $tenant): int
    {
        $tenant->loadMissing('plan');
        $megabytes = $tenant->plan?->max_upload_mb;

        return (int) ($megabytes === null ? 20 : $megabytes) * 1024 * 1024;
    }

    public function usedBytes(Tenant $tenant): int
    {
        $pdf = (int) TenantQuery::forTenant(Material::class, $tenant->id)
            ->where('type', MaterialType::Pdf->value)
            ->sum('file_size');

        $covers = 0;

        TenantQuery::forTenant(Course::class, $tenant->id)
            ->whereNotNull('cover_path')
            ->pluck('cover_path')
            ->each(function (mixed $path) use (&$covers): void {
                $covers += $this->publicSize(CourseCover::disk(), $path);
            });

        return $pdf + $covers + $this->publicSize(TenantLogo::disk(), $tenant->logo_path);
    }

    /**
     * Null bila unggahan boleh disimpan.
     */
    public function rejection(Tenant $tenant, int $bytes, int $replacingBytes = 0): ?string
    {
        if ($bytes > PhpUploadLimit::maxBytes()) {
            return PhpUploadLimit::rejectedMessage();
        }

        if ($bytes > $this->maxUploadBytes($tenant)) {
            return $this->tooLargeMessage($tenant);
        }

        $used = max(0, $this->usedBytes($tenant) - max(0, $replacingBytes));

        if ($used + $bytes > $this->limitBytes($tenant)) {
            return $this->fullMessage($tenant, $used);
        }

        return null;
    }

    public function tooLargeMessage(Tenant $tenant): string
    {
        $megabytes = (int) round($this->maxUploadBytes($tenant) / 1024 / 1024);

        return "Berkas melebihi batas unggah paket ({$megabytes} MB per file). Perkecil file lalu coba lagi.";
    }

    public function fullMessage(Tenant $tenant, ?int $used = null): string
    {
        $used ??= $this->usedBytes($tenant);
        $limit = $this->limitBytes($tenant);

        return 'Kuota penyimpanan bimbel penuh. Terpakai '.$this->megabytes($used).' MB dari '.$this->megabytes($limit).' MB. Hapus berkas lain atau naikkan kuota paket.';
    }

    private function publicSize(string $disk, mixed $path): int
    {
        if (! is_string($path) || $path === '') {
            return 0;
        }

        $normalized = TenantLogo::normalize($path);

        if ($normalized === null || ! Storage::disk($disk)->exists($normalized)) {
            return 0;
        }

        return (int) Storage::disk($disk)->size($normalized);
    }

    private function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1, '.', ''), '0'), '.');
    }
}
