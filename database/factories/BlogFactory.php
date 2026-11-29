<?php

namespace Database\Factories;

use App\Models\Blog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Blog>
 */
class BlogFactory extends Factory
{
    public function definition(): array
    {
        $titleEn = $this->faker->unique()->sentence(4);

        return [
            'title_ar'         => $this->faker->sentence(4),
            'title_en'         => $titleEn,
            'content_ar'       => '<p>' . $this->faker->paragraph() . '</p>',
            'content_en'       => '<p>' . $this->faker->paragraph() . '</p>',
            'slug'             => Str::slug($titleEn),
            'seo_title'        => null,
            'meta_description' => null,
            'author_name'      => Blog::DEFAULT_AUTHOR_NAME,
            'status'           => Blog::STATUS_DRAFT,
            'featured_image'   => null,
            'og_image'         => null,
            'read_time'        => 3,
            'published_at'     => null,
        ];
    }

    public function published(?\DateTimeInterface $publishedAt = null): static
    {
        return $this->state(fn () => [
            'status'       => Blog::STATUS_PUBLISHED,
            'published_at' => $publishedAt ?? now()->subHour(),
        ]);
    }

    public function draft(?\DateTimeInterface $publishedAt = null): static
    {
        return $this->state(fn () => [
            'status'       => Blog::STATUS_DRAFT,
            'published_at' => $publishedAt,
        ]);
    }

    public function scheduled(?\DateTimeInterface $publishedAt = null): static
    {
        return $this->state(fn () => [
            'status'       => Blog::STATUS_PUBLISHED,
            'published_at' => $publishedAt ?? now()->addDay(),
        ]);
    }
}
