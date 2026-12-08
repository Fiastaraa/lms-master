<?php

namespace App\Models;

use App\Enums\PlanInterval;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'interval',
        'price_idr',
        'yearly_discount_percent',
        'student_limit',
        'storage_quota_mb',
        'max_upload_mb',
        'has_online_class_addon',
        'addon_price_idr',
        'is_freepass',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval' => PlanInterval::class,
            'price_idr' => 'integer',
            'yearly_discount_percent' => 'decimal:2',
            'student_limit' => 'integer',
            'storage_quota_mb' => 'integer',
            'max_upload_mb' => 'integer',
            'has_online_class_addon' => 'boolean',
            'addon_price_idr' => 'integer',
            'is_freepass' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Tenant, $this>
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    protected static function booted(): void
    {
        static::deleting(function (Plan $plan): void {
            if ($plan->tenants()->exists()) {
                throw ValidationException::withMessages([
                    'plan' => 'Paket masih dipakai tenant dan tidak bisa dihapus.',
                ]);
            }
        });
    }
}
