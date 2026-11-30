<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductMedia>
 */
class ProductMediaFactory extends Factory
{
    protected $model = ProductMedia::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'type' => ProductMedia::TYPE_IMAGE,
            'path' => 'products/1/'.Str::uuid().'.jpg',
            'thumbnail_path' => null,
            'alt_ar' => null,
            'alt_en' => null,
            'sort_order' => 0,
            'is_primary' => false,
            'mime' => 'image/jpeg',
            'size_bytes' => 10240,
            'width' => 800,
            'height' => 800,
            'duration_seconds' => null,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn () => ['is_primary' => true]);
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'type' => ProductMedia::TYPE_VIDEO,
            'path' => 'products/1/'.Str::uuid().'.mp4',
            'mime' => 'video/mp4',
            'is_primary' => false,
            'width' => null,
            'height' => null,
            'duration_seconds' => 15,
        ]);
    }
}
