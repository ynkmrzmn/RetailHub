<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $price = fake()->numberBetween(150, 9_900);   // RM 1.50 to RM 99.00

        return [
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####??')),
            'barcode' => fake()->unique()->ean13(),
            'name' => ucwords(fake()->words(3, true)),
            'category_id' => Category::factory(),
            'price_sen' => $price,
            'cost_sen' => (int) round($price * 0.7),
            'is_active' => true,
        ];
    }

    public function priced(int $priceSen): static
    {
        return $this->state(fn () => ['price_sen' => $priceSen, 'cost_sen' => (int) round($priceSen * 0.7)]);
    }
}
