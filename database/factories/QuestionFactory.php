<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Tenancy\TenantQuery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    protected $model = Question::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'quiz_id' => fn (array $attributes) => Quiz::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'body' => fake()->sentence(6).'?',
            'position' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }

    /**
     * Soal hanya boleh lewat penulis atomik, jadi factory tidak menyimpan
     * baris questions lalu menambahkan opsi satu per satu.
     */
    public function create($attributes = [], ?Model $parent = null)
    {
        if (! empty($attributes)) {
            return $this->state($attributes)->create([], $parent);
        }

        $count = $this->count ?? 1;
        $this->count = null;

        if ($count < 1) {
            return $this->newModel()->newCollection();
        }

        $created = $this->newModel()->newCollection();

        for ($i = 0; $i < $count; $i++) {
            $created->push($this->persistDraft());
        }

        return $count === 1 ? $created->first() : $created;
    }

    private function persistDraft(): Question
    {
        /** @var Question $draft */
        $draft = parent::make();

        $quiz = TenantQuery::findAny(Quiz::class, (int) $draft->quiz_id);

        if (! $quiz instanceof Quiz) {
            throw new \RuntimeException('Factory soal membutuhkan kuis pada bimbel yang sama.');
        }

        return Question::createWithOptions($quiz, (string) $draft->body, [
            ['body' => 'Pilihan A', 'is_correct' => true],
            ['body' => 'Pilihan B', 'is_correct' => false],
            ['body' => 'Pilihan C', 'is_correct' => false],
            ['body' => 'Pilihan D', 'is_correct' => false],
        ], $draft->position === null ? null : (int) $draft->position);
    }
}
