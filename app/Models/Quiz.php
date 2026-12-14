<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'module_id',
        'title',
        'pass_score',
        'max_attempts',
        'duration_minutes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pass_score' => 'integer',
            'max_attempts' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Quiz $quiz): void {
            $module = TenantQuery::findAny(Module::class, (int) $quiz->module_id);

            if ($quiz->tenant_id === null && $module instanceof Module) {
                $quiz->tenant_id = $module->tenant_id;
            }

            $tenantId = (int) $quiz->tenant_id;

            if (! $module instanceof Module || (int) $module->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'module_id' => 'Kuis harus berada di modul bimbel yang sama.',
                ]);
            }

            if ($quiz->pass_score === null) {
                $quiz->pass_score = 75;
            }

            if ($quiz->pass_score < 0 || $quiz->pass_score > 100) {
                throw ValidationException::withMessages([
                    'pass_score' => 'Nilai lulus harus antara 0 sampai 100.',
                ]);
            }

            if ($quiz->max_attempts !== null && $quiz->max_attempts < 1) {
                throw ValidationException::withMessages([
                    'max_attempts' => 'Batas percobaan minimal 1 kali.',
                ]);
            }

            if ($quiz->duration_minutes !== null && $quiz->duration_minutes < 1) {
                throw ValidationException::withMessages([
                    'duration_minutes' => 'Durasi kuis minimal 1 menit.',
                ]);
            }
        });

        static::deleting(function (Quiz $quiz): void {
            $quiz->attempts()->orderBy('id')->get()->each->delete();
            $quiz->questions()->orderBy('id')->get()->each->delete();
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

    /**
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->orderBy('id');
    }
}
