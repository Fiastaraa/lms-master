<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Quizzes\QuestionOptionWriter;
use App\Tenancy\TenantQuery;
use Database\Factories\OptionFactory;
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

            $option->assertResultingSet(includeSelf: true);
        });

        static::deleting(function (Option $option): void {
            if (self::$guardBypassQuestionId === (int) $option->question_id) {
                return;
            }

            $option->assertResultingSet(includeSelf: false);
        });
    }

    /**
     * Hasil akhir opsi di luar penggantian atomik harus tetap 2–5 pilihan
     * dengan tepat satu jawaban benar. Penulis atomik melewati pemeriksaan ini
     * lalu memvalidasi seluruh set sebelum commit.
     */
    private function assertResultingSet(bool $includeSelf): void
    {
        $query = TenantQuery::forTenant(self::class, (int) $this->tenant_id)
            ->where('question_id', (int) $this->question_id);

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        $count = (int) (clone $query)->count() + ($includeSelf ? 1 : 0);
        $correct = (int) (clone $query)->where('is_correct', true)->count()
            + ($includeSelf && $this->is_correct ? 1 : 0);

        if ($correct !== 1) {
            throw ValidationException::withMessages([
                'is_correct' => 'Setiap soal harus memiliki tepat satu jawaban benar.',
            ]);
        }

        if ($count < QuestionOptionWriter::MIN_OPTIONS || $count > QuestionOptionWriter::MAX_OPTIONS) {
            throw ValidationException::withMessages([
                'options' => 'Setiap soal harus memiliki 2 sampai 5 pilihan jawaban.',
            ]);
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
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
