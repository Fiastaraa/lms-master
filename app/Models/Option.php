<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\OptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class Option extends Model
{
    /** @use HasFactory<OptionFactory> */
    use BelongsToTenant, HasFactory;

    private static ?int $guardBypassQuestionId = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'question_id',
        'body',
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

    /**
     * Dipakai oleh QuestionOptionWriter / Question::deleting agar penggantian
     * atau penghapusan opsi berjalan atomik tanpa memicu guard parsial.
     */
    public static function withoutSingleCorrectGuard(int $questionId, callable $callback): mixed
    {
        $previous = self::$guardBypassQuestionId;
        self::$guardBypassQuestionId = $questionId;

        try {
            return $callback();
        } finally {
            self::$guardBypassQuestionId = $previous;
        }
    }

    protected static function booted(): void
    {
        static::saving(function (Option $option): void {
            $question = TenantQuery::findAny(Question::class, (int) $option->question_id);

            if ($option->tenant_id === null && $question instanceof Question) {
                $option->tenant_id = $question->tenant_id;
            }

            $tenantId = (int) $option->tenant_id;

            if (! $question instanceof Question || (int) $question->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'question_id' => 'Pilihan harus berada di soal bimbel yang sama.',
                ]);
            }

            $option->is_correct = (bool) $option->is_correct;

            if (self::$guardBypassQuestionId === (int) $question->id) {
                return;
            }

            $otherCorrectExists = TenantQuery::forTenant(self::class, $tenantId)
                ->where('question_id', $question->id)
                ->where('is_correct', true)
                ->when($option->exists, fn (Builder $query) => $query->whereKeyNot($option->id))
                ->exists();

            if ($option->is_correct && $otherCorrectExists) {
                throw ValidationException::withMessages([
                    'is_correct' => 'Setiap soal hanya boleh memiliki satu jawaban benar.',
                ]);
            }

            if ($option->exists && $option->isDirty('is_correct') && ! $option->is_correct && ! $otherCorrectExists) {
                throw ValidationException::withMessages([
                    'is_correct' => 'Setiap soal harus memiliki tepat satu jawaban benar.',
                ]);
            }
        });

        static::deleting(function (Option $option): void {
            if (self::$guardBypassQuestionId === (int) $option->question_id) {
                return;
            }

            if ((bool) $option->getOriginal('is_correct') || $option->is_correct) {
                throw ValidationException::withMessages([
                    'is_correct' => 'Tidak dapat menghapus satu-satunya jawaban benar pada soal.',
                ]);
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
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
