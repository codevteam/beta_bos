<?php

namespace Database\Factories;

use App\Models\MediaAsset;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MediaAsset>
 */
class MediaAssetFactory extends Factory
{
    protected $model = MediaAsset::class;

    public function definition(): array
    {
        $extension = fake()->randomElement(['jpg', 'png', 'webp']);
        $originalName = fake()->word().'.'.$extension;

        return [
            'tenant_id' => Tenant::factory(),
            'uuid' => (string) Str::orderedUuid(),
            'collection' => 'product',
            'original_name' => $originalName,
            'mime_type' => fake()->mimeType(),
            'size' => fake()->numberBetween(1024, 5_242_880),
            'storage_key' => fake()->filePath(),
            'sha256' => hash('sha256', fake()->text()),
            'status' => 'active',
        ];
    }

    public function forCategory(): static
    {
        return $this->state(fn (array $attributes) => [
            'collection' => 'category',
        ]);
    }

    public function forProduct(): static
    {
        return $this->state(fn (array $attributes) => [
            'collection' => 'product',
        ]);
    }

    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'deleted',
        ]);
    }
}
