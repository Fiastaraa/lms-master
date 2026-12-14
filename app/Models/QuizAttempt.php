<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\QuizAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'quiz_id',
        'student_id',
        'score',
        'passed',
        'started_at',
        'submitted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'passed' => 'boolean',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (QuizAttempt $attempt): void {
            $quiz = TenantQuery::findAny(Quiz::class, (int) $attempt->quiz_id);
            $student = TenantQuery::findAny(User::class, (int) $attempt->student_id);

            if ($attempt->tenant_id === null && $quiz instanceof Quiz) {
                $attempt->tenant_id = $quiz->tenant_id;
            }

            $tenantId = (int) $attempt->tenant_id;

            if (! $quiz instanceof Quiz || (int) $quiz->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'quiz_id' => 'Percobaan kuis harus berada di bimbel yang sama.',
                ]);
            }

            if (! $student instanceof User || (int) $student->tenant_id !== $tenantId || $student->roleName() !== RoleName::Siswa) {
                throw ValidationException::withMessages([
                    'student_id' => 'Peserta kuis harus akun siswa di bimbel yang sama.',
                ]);
            }

            if ($attempt->started_at === null) {
                $attempt->started_at = now();
            }

            if ($attempt->passed === null) {
                $attempt->passed = false;
            }
        });

        static::deleting(function (QuizAttempt $attempt): void {
            $attempt->answers()->orderBy('id')->get()->each->delete();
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
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * @return HasMany<AttemptAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'attempt_id')->orderBy('id');
    }
}
