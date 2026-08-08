<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'tenant_id' => null,
            'sku' => 'SKU-'.fake()->unique()->numerify('#######'),
            'name' => fake()->optional()->word(),
            'price' => fake()->numberBetween(100_000, 10_000_000),
            'compare_at_price' => fake()->optional()->numberBetween(100_000, 15_000_000),
            'stock_quantity' => fake()->numberBetween(0, 100),
            'status' => 'active',
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ProductVariant $variant): void {
            if ($variant->tenant_id !== null) {
                return;
            }

            $product = $variant->relationLoaded('product')
                ? $variant->product
                : Product::withoutGlobalScopes()->find($variant->product_id);

            if ($product !== null) {
                $variant->tenant_id = $product->tenant_id;
            }
        });
    }

    public function inStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_quantity' => fake()->numberBetween(1, 100),
        ]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_quantity' => 0,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'draft',
        ]);
    }
}
