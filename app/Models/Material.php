<?php

namespace App\Models;

use App\Enums\MaterialType;
use App\Materials\MaterialFile;
use App\Materials\RichText;
use App\Materials\StorageQuota;
use App\Materials\YoutubeUrl;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'module_id',
        'type',
        'title',
        'youtube_video_id',
        'file_path',
        'original_name',
        'file_size',
        'body',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MaterialType::class,
            'file_size' => 'integer',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Material $material): void {
            $module = TenantQuery::findAny(Module::class, (int) $material->module_id);

            if (! $module instanceof Module) {
                throw ValidationException::withMessages([
                    'module_id' => 'Materi harus berada di modul bimbel yang sama.',
                ]);
            }

            if ($material->tenant_id === null) {
                $material->tenant_id = $module->tenant_id;
            }

            $tenantId = (int) $material->tenant_id;

            if ((int) $module->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'module_id' => 'Materi harus berada di modul bimbel yang sama.',
                ]);
            }

            if ($material->position === null) {
                $max = TenantQuery::forTenant(self::class, $tenantId)
                    ->where('module_id', $module->id)
                    ->when($material->exists, fn (Builder $query) => $query->whereKeyNot($material->id))
                    ->max('position');

                $material->position = ((int) $max) + 1;
            }

            $tenant = TenantQuery::findAny(Tenant::class, $tenantId);
            $previousFile = $material->exists ? $material->getOriginal('file_path') : null;

            if ($material->type === MaterialType::Text) {
                $material->body = app(RichText::class)->clean($material->body);
                $material->youtube_video_id = null;
                $material->clearStoredFile();
            } elseif ($material->type === MaterialType::Youtube) {
                if (! YoutubeUrl::isId($material->youtube_video_id)) {
                    throw ValidationException::withMessages([
                        'youtube_url' => YoutubeUrl::MESSAGE,
                    ]);
                }

                $material->body = null;
                $material->clearStoredFile();
            } elseif ($material->type === MaterialType::Pdf) {
                $material->body = null;
                $material->youtube_video_id = null;
                $material->keepPdf($tenant instanceof Tenant ? $tenant : null);
            }

            if ($tenant instanceof Tenant && is_string($previousFile) && $previousFile !== $material->file_path) {
                MaterialFile::deleteIfOwned($tenant, $previousFile);
            }
        });

        static::deleting(function (Material $material): void {
            $material->completions()->orderBy('id')->get()->each->delete();

            $tenant = TenantQuery::findAny(Tenant::class, (int) $material->tenant_id);

            if ($tenant instanceof Tenant) {
                MaterialFile::deleteIfOwned($tenant, $material->file_path);
            }
        });
    }

    private function clearStoredFile(): void
    {
        $this->file_path = null;
        $this->file_size = null;
        $this->original_name = null;
    }

    private function keepPdf(?Tenant $tenant): void
    {
        if ($this->file_path === null || $this->file_path === '') {
            $this->clearStoredFile();

            return;
        }

        if (! $tenant instanceof Tenant || ! MaterialFile::isOwned($tenant, $this->file_path)) {
            throw ValidationException::withMessages([
                'file_path' => 'Berkas PDF harus berada di folder bimbel ini.',
            ]);
        }

        if ($this->exists && ! $this->isDirty('file_path')) {
            return;
        }

        $bytes = MaterialFile::size($this->file_path);
        $replacing = $this->exists ? (int) $this->getOriginal('file_size') : 0;
        $message = app(StorageQuota::class)->rejection($tenant, $bytes, $replacing);

        if ($message !== null) {
            MaterialFile::deleteIfOwned($tenant, $this->file_path);
            $this->file_path = $this->exists ? $this->getOriginal('file_path') : null;

            throw ValidationException::withMessages([
                'file_path' => $message,
            ]);
        }

        $this->file_size = $bytes;

        if (is_string($this->original_name) && $this->original_name !== '') {
            $this->original_name = MaterialFile::downloadName($this->original_name);
        }
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Module, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * @return HasMany<MaterialCompletion, $this>
     */
    public function completions(): HasMany
    {
        return $this->hasMany(MaterialCompletion::class)->orderBy('id');
    }
}
