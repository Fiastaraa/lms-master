<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\AttemptAnswerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class AttemptAnswer extends Model
{
    /** @use HasFactory<AttemptAnswerFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'attempt_id',
        'question_id',
        'option_id',
        'is_correct',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AttemptAnswer $answer): void {
            $attempt = TenantQuery::findAny(QuizAttempt::class, (int) $answer->attempt_id);
            $question = TenantQuery::findAny(Question::class, (int) $answer->question_id);

            if ($answer->tenant_id === null && $attempt instanceof QuizAttempt) {
                $answer->tenant_id = $attempt->tenant_id;
            }

            $tenantId = (int) $answer->tenant_id;

            if (! $attempt instanceof QuizAttempt || (int) $attempt->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'attempt_id' => 'Jawaban harus berada di percobaan kuis bimbel yang sama.',
                ]);
            }

            if (
                ! $question instanceof Question
                || (int) $question->tenant_id !== $tenantId
                || (int) $question->quiz_id !== (int) $attempt->quiz_id
            ) {
                throw ValidationException::withMessages([
                    'question_id' => 'Soal harus berasal dari kuis yang sedang dikerjakan.',
                ]);
            }

            $duplicate = TenantQuery::forTenant(self::class, $tenantId)
                ->where('attempt_id', $attempt->id)
                ->where('question_id', $question->id)
                ->when($answer->exists, fn (Builder $query) => $query->whereKeyNot($answer->id))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'question_id' => 'Soal ini sudah dijawab pada percobaan ini.',
                ]);
            }

            if ($answer->option_id !== null) {
                $option = TenantQuery::findAny(Option::class, (int) $answer->option_id);

                if (
                    ! $option instanceof Option
                    || (int) $option->tenant_id !== $tenantId
                    || (int) $option->question_id !== (int) $question->id
                ) {
                    throw ValidationException::withMessages([
                        'option_id' => 'Pilihan jawaban harus milik soal yang sama.',
                    ]);
                }

                $answer->is_correct = (bool) $option->is_correct;
            } else {
                $answer->is_correct = false;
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
     * @return BelongsTo<QuizAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'attempt_id');
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /**
     * @return BelongsTo<Option, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }
}
