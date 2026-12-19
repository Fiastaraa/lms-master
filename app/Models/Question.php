<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Quizzes\QuestionOptionWriter;
use App\Tenancy\TenantQuery;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'quiz_id',
        'body',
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
        static::creating(function (Question $question): void {
            if (! QuestionOptionWriter::isAtomic()) {
                throw ValidationException::withMessages([
                    'body' => 'Soal harus disimpan bersama 2 sampai 5 pilihan dan tepat satu jawaban benar.',
                ]);
            }
        });

        static::saving(function (Question $question): void {
            $quiz = TenantQuery::findAny(Quiz::class, (int) $question->quiz_id);

            if ($question->tenant_id === null && $quiz instanceof Quiz) {
                $question->tenant_id = $quiz->tenant_id;
            }

            $tenantId = (int) $question->tenant_id;

            if (! $quiz instanceof Quiz || (int) $quiz->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'quiz_id' => 'Soal harus berada di kuis bimbel yang sama.',
                ]);
            }

            if ($question->position === null) {
                $max = TenantQuery::forTenant(self::class, $tenantId)
                    ->where('quiz_id', $quiz->id)
                    ->when($question->exists, fn (Builder $query) => $query->whereKeyNot($question->id))
                    ->max('position');

                $question->position = ((int) $max) + 1;
            }
        });

        static::deleting(function (Question $question): void {
            Option::withoutSingleCorrectGuard((int) $question->id, function () use ($question): void {
                $question->options()->orderBy('id')->get()->each->delete();
            });
        });
    }

    /**
     * @param  array<int, array{body?: mixed, is_correct?: mixed}>  $options
     */
    public static function createWithOptions(Quiz $quiz, string $body, array $options, ?int $position = null): self
    {
        return QuestionOptionWriter::create($quiz, $body, $options, $position);
    }

    /**
     * @param  array<int, array{body?: mixed, is_correct?: mixed}>  $options
     * @return Collection<int, Option>
     */
    public function syncOptions(array $options): Collection
    {
        return QuestionOptionWriter::sync($this, $options);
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
     * @return HasMany<Option, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('id');
    }

    /**
     * @return HasMany<AttemptAnswer, $this>
     */
    public function attemptAnswers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }
}
