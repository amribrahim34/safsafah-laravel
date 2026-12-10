<?php

namespace App\Services\Website;

use App\Models\Blog;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class BlogService
{
    public function getAllBlogsPaginated($search = null, $categoryId = null, $categorySlug = null, $limit = 15)
    {
        return Blog::query()
            ->with('blogCategories')
            ->published()
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('title_ar', 'like', "%{$search}%")
                    ->orWhere('title_en', 'like', "%{$search}%");
            }))
            ->when($categoryId, fn ($q) => $q->whereHas('blogCategories', fn ($q) => $q->where('blog_categories.id', $categoryId)))
            ->when($categorySlug && ! $categoryId, fn ($q) => $q->whereHas('blogCategories', fn ($q) => $q->where('blog_categories.slug', $categorySlug)))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate((int) $limit);
    }

    public function getBlogBySlug($selector)
    {
        $baseQuery = Blog::with('blogCategories')->published();

        $blog = (clone $baseQuery)->where('slug', $selector)->first();

        if (! $blog && ($id = app(SlugRedirectService::class)->resolveId('blogs', (string) $selector))) {
            $blog = (clone $baseQuery)->where('id', $id)->first();
        }

        if (! $blog && ctype_digit((string) $selector)) {
            $blog = (clone $baseQuery)->where('id', (int) $selector)->first();
        }

        if (! $blog) {
            throw (new ModelNotFoundException())->setModel(Blog::class, [$selector]);
        }

        return $blog;
    }
}
