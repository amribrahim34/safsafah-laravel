<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ActiveIngredient>
 */
class ActiveIngredientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = fake()->unique()->numberBetween(1, 999999);
        $nameEn = fake()->words(2, true);
        $nameAr = 'مكون-'.$suffix;

        return [
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'slug_en' => clean_slug($nameEn.'-'.$suffix),
            'slug_ar' => arabic_slug($nameAr),
            'is_active' => true,
        ];
    }
}
