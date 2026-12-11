<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductSupplierPrice>
 */
class ProductSupplierPriceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id'      => Product::factory(),
            'supplier_id'     => Supplier::factory(),
            'price'           => fake()->randomFloat(2, 5, 500),
            'is_available'    => true,
            'last_checked_at' => now(),
        ];
    }

    public function unavailable(): static
    {
        return $this->state(fn () => ['is_available' => false]);
    }
}
