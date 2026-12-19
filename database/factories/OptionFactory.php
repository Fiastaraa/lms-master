<?php

namespace Database\Factories;

use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<Option>
 */
class OptionFactory extends Factory
{
    protected $model = Option::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'body' => fake()->sentence(2),
            'is_correct' => false,
        ];
    }

    public function correct(): static
    {
        return $this->state([
            'is_correct' => true,
        ]);
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }

    /**
     * Satu baris opsi tetap milik soal yang sudah valid (2–5 opsi, tepat 1 benar).
     * Saudara opsi ikut tersimpan supaya aturan domain tidak dilanggar factory.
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

    private function persistDraft(): Option
    {
        /** @var Option $draft */
        $draft = parent::make();

        $quiz = Quiz::factory()->create([
            'tenant_id' => $draft->tenant_id,
        ]);

        $partner = 'pasangan-'.Str::uuid();
        $options = $draft->is_correct
            ? [
                ['body' => $draft->body, 'is_correct' => true],
                ['body' => $partner, 'is_correct' => false],
            ]
            : [
                ['body' => $partner, 'is_correct' => true],
                ['body' => $draft->body, 'is_correct' => false],
            ];

        $question = Question::createWithOptions($quiz, 'Soal '.fake()->sentence(3), $options);

        return $question->options()->where('body', $draft->body)->firstOrFail();
    }
}
