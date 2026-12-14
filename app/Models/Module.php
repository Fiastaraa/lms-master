<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\ModuleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Module extends Model
{
    /** @use HasFactory<ModuleFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'course_id',
        'title',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Module $module): void {
            $course = TenantQuery::findAny(Course::class, (int) $module->course_id);

            // Permintaan Livewire panel tidak lewat middleware tenant, jadi tenant_id
            // sering kosong. Modul mengikuti bimbel kursus induknya.
            if ($module->tenant_id === null && $course instanceof Course) {
                $module->tenant_id = $course->tenant_id;
            }

            $tenantId = (int) $module->tenant_id;

            if (! $course instanceof Course || (int) $course->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'title' => 'Modul harus berada di kursus bimbel yang sama.',
                ]);
            }

            if ($module->position === null) {
                $max = TenantQuery::forTenant(self::class, $tenantId)
                    ->where('course_id', $course->id)
                    ->when($module->exists, fn (Builder $query) => $query->whereKeyNot($module->id))
                    ->max('position');

                $module->position = ((int) $max) + 1;
            }
        });

        static::deleting(function (Module $module): void {
            $module->materials()->orderBy('id')->get()->each->delete();
            $module->quizzes()->orderBy('id')->get()->each->delete();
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
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return HasMany<Material, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(Material::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Quiz, $this>
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class)->orderBy('id');
    }
}
