<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BlogCategory>
 */
class BlogCategoryFactory extends Factory
{
    public function definition(): array
    {
        $nameEn = $this->faker->unique()->words(2, true);

        return [
            'name_ar' => $this->faker->word(),
            'name_en' => $nameEn,
            'slug'    => Str::slug($nameEn),
        ];
    }
}
