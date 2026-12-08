<?php

namespace App\Models;

use App\Enums\MaterialType;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
            $tenantId = (int) $material->tenant_id;
            $module = TenantQuery::findAny(Module::class, (int) $material->module_id);

            if (! $module instanceof Module || (int) $module->tenant_id !== $tenantId) {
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
        });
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
}
