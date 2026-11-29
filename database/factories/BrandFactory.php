<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Brand>
 */
class BrandFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nameEn = $this->faker->unique()->company();

        return [
            'name_ar' => $this->faker->company(),
            'name_en' => $nameEn,
            'slug' => Str::slug($nameEn),
            'logo' => $this->faker->imageUrl(),
        ];
    }
}
