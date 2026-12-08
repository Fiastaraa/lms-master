<?php

namespace Database\Factories;

use App\Enums\MaterialType;
use App\Materials\YoutubeUrl;
use App\Models\Material;
use App\Models\Module;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    protected $model = Material::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'module_id' => fn (array $attributes) => Module::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'type' => MaterialType::Text,
            'title' => fake()->sentence(3),
            'youtube_video_id' => null,
            'file_path' => null,
            'file_size' => null,
            'body' => fake()->paragraph(),
            'position' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Material $material): void {
            if ($material->type === MaterialType::Youtube && ! YoutubeUrl::isId($material->youtube_video_id)) {
                $material->youtube_video_id = 'dQw4w9WgXcQ';
            }
        });
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state([
            'tenant_id' => $tenant->id,
        ]);
    }

    public function youtube(): static
    {
        return $this->state([
            'type' => MaterialType::Youtube,
            'youtube_video_id' => 'dQw4w9WgXcQ',
            'body' => null,
        ]);
    }

    public function pdf(): static
    {
        return $this->state([
            'type' => MaterialType::Pdf,
            'file_path' => null,
            'file_size' => 1024,
            'body' => null,
        ]);
    }
}
