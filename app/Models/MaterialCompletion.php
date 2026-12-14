<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\MaterialCompletionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat penyelesaian satu materi oleh seorang siswa secara idempoten per tenant.
 */
class MaterialCompletion extends Model
{
    /** @use HasFactory<MaterialCompletionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'material_id',
        'student_id',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MaterialCompletion $completion): void {
            $material = TenantQuery::findAny(Material::class, (int) $completion->material_id);
            $student = TenantQuery::findAny(User::class, (int) $completion->student_id);

            if ($completion->tenant_id === null && $material instanceof Material) {
                $completion->tenant_id = $material->tenant_id;
            }

            $tenantId = (int) $completion->tenant_id;

            if (! $material instanceof Material || (int) $material->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'material_id' => 'Penyelesaian materi harus berada di bimbel yang sama.',
                ]);
            }

            if (! $student instanceof User || (int) $student->tenant_id !== $tenantId || $student->roleName() !== RoleName::Siswa) {
                throw ValidationException::withMessages([
                    'student_id' => 'Penyelesaian materi hanya dapat dicatat untuk siswa di bimbel yang sama.',
                ]);
            }

            if ($completion->completed_at === null) {
                $completion->completed_at = now();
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
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
