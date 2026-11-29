<?php

namespace App\Services\Admin;

use App\Models\Blog;
use App\Services\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BlogService
{
    public function __construct(private FileUploadService $fileUploadService) {}

    public function getAllBlogsPaginated($search = null, $categoryId = null, $status = null)
    {
        return Blog::query()
            ->with('blogCategories')
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('title_ar', 'like', "%{$search}%")
                    ->orWhere('title_en', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('author_name', 'like', "%{$search}%")
                    ->orWhere('seo_title', 'like', "%{$search}%");
            }))
            ->when($categoryId, fn ($q) => $q->whereHas('blogCategories', fn ($q) => $q->where('blog_categories.id', $categoryId)))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15);
    }

    public function getBlogById($id)
    {
        return Blog::with('blogCategories')->findOrFail($id);
    }

    public function createBlog($data)
    {
        $data = sanitize_plain_fields($data, ['seo_title', 'meta_description', 'author_name']);

        if (empty($data['author_name'])) {
            $data['author_name'] = Blog::DEFAULT_AUTHOR_NAME;
        }

        if (empty($data['status'])) {
            $data['status'] = Blog::STATUS_DRAFT;
        }

        if (empty($data['slug'])) {
            $data['slug'] = unique_localized_slug('blogs', $data['title_en'] ?? null, $data['title_ar']);
        }

        $data['read_time'] = $this->calculateReadTime($data['content_ar'] ?? '');

        $imageLabel = $this->resolveUploadLabel($data['title_en'] ?? null, $data['title_ar']);

        if (isset($data['featured_image']) && $data['featured_image'] instanceof UploadedFile) {
            $data['featured_image'] = $this->fileUploadService->upload($data['featured_image'], 'blogs', $imageLabel);
        }

        if (isset($data['og_image']) && $data['og_image'] instanceof UploadedFile) {
            $ogLabel = $this->resolveUploadLabel($data['title_en'] ?? null, $data['title_ar'], 'og');
            $data['og_image'] = $this->fileUploadService->upload($data['og_image'], 'blogs', $ogLabel);
        }

        $categoryIds = $data['blog_category_ids'] ?? [];
        unset($data['blog_category_ids']);

        $blog = Blog::create($data);
        $blog->blogCategories()->sync($categoryIds);

        return $blog->load('blogCategories');
    }

    public function updateBlog($id, $data)
    {
        $blog = Blog::findOrFail($id);
        $wasPublished = $blog->status === Blog::STATUS_PUBLISHED
            || ($blog->published_at !== null && $blog->published_at->lte(now()));

        $data = sanitize_plain_fields($data, ['seo_title', 'meta_description', 'author_name']);

        if (array_key_exists('author_name', $data) && empty($data['author_name'])) {
            $data['author_name'] = Blog::DEFAULT_AUTHOR_NAME;
        }

        $newTitleEn = array_key_exists('title_en', $data) ? $data['title_en'] : $blog->title_en;
        $newTitleAr = array_key_exists('title_ar', $data) ? $data['title_ar'] : $blog->title_ar;
        $titleChanged = (array_key_exists('title_en', $data) && $data['title_en'] !== $blog->title_en)
            || (array_key_exists('title_ar', $data) && $data['title_ar'] !== $blog->title_ar);

        // Lock auto-generated slugs once published; only explicit non-empty slug edits update them.
        if (array_key_exists('slug', $data)) {
            if (empty($data['slug'])) {
                if ($wasPublished) {
                    unset($data['slug']);
                } else {
                    $data['slug'] = unique_localized_slug('blogs', $newTitleEn, $newTitleAr, $blog->id);
                }
            }
        } elseif (! $wasPublished && $titleChanged) {
            $data['slug'] = unique_localized_slug('blogs', $newTitleEn, $newTitleAr, $blog->id);
        }

        if (isset($data['content_ar'])) {
            $data['read_time'] = $this->calculateReadTime($data['content_ar']);
        }

        $imageLabel = $this->resolveUploadLabel($newTitleEn, $newTitleAr);

        if (isset($data['featured_image']) && $data['featured_image'] instanceof UploadedFile) {
            $data['featured_image'] = $this->fileUploadService->updateImage($blog->featured_image, $data['featured_image'], 'blogs', $imageLabel);
        }

        if (isset($data['og_image']) && $data['og_image'] instanceof UploadedFile) {
            $oldOgPath = $this->isLocalStoragePath($blog->og_image) ? $blog->og_image : null;
            $ogLabel = $this->resolveUploadLabel($newTitleEn, $newTitleAr, 'og');
            $data['og_image'] = $this->fileUploadService->updateImage($oldOgPath, $data['og_image'], 'blogs', $ogLabel);
        } elseif (array_key_exists('og_image', $data) && $this->isLocalStoragePath($blog->og_image) && $data['og_image'] !== $blog->og_image) {
            Storage::disk('public')->delete($blog->og_image);
        }

        $categoryIds = $data['blog_category_ids'] ?? null;
        unset($data['blog_category_ids']);

        $blog->update($data);

        if ($categoryIds !== null) {
            $blog->blogCategories()->sync($categoryIds);
        }

        return $blog->load('blogCategories');
    }

    public function deleteBlog($id)
    {
        $blog = Blog::findOrFail($id);

        if ($this->isLocalStoragePath($blog->featured_image)) {
            Storage::disk('public')->delete($blog->featured_image);
        }

        if ($this->isLocalStoragePath($blog->og_image)) {
            Storage::disk('public')->delete($blog->og_image);
        }

        return $blog->delete();
    }

    public function uploadContentImage(UploadedFile $image): array
    {
        $dimensions = @getimagesize($image->getRealPath());
        $width = is_array($dimensions) && isset($dimensions[0]) ? (int) $dimensions[0] : null;
        $height = is_array($dimensions) && isset($dimensions[1]) ? (int) $dimensions[1] : null;

        $baseName = pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = Str::slug($baseName);
        $extension = strtolower($image->guessExtension() ?: $image->getClientOriginalExtension() ?: 'jpg');
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }

        $filename = ($slug !== '' ? $slug : 'blog-image') . '-' . Str::uuid() . '.' . $extension;
        $path = Storage::disk('public')->putFileAs('blogs/content', $image, $filename);

        if (! $path) {
            throw new \RuntimeException('Failed to store uploaded blog image.');
        }

        return [
            'url'    => asset('storage/' . $path),
            'path'   => $path,
            'width'  => $width,
            'height' => $height,
        ];
    }

    private function resolveUploadLabel(?string $titleEn, ?string $titleAr, ?string $suffix = null): string
    {
        $base = Str::slug((string) ($titleEn ?: $titleAr));
        if ($base === '') {
            $base = 'blog-' . Str::lower(Str::random(8));
        }

        return $suffix ? "{$base}-{$suffix}" : $base;
    }

    private function isLocalStoragePath(?string $path): bool
    {
        return (bool) $path && ! Str::startsWith($path, ['http://', 'https://', '/']);
    }

    private function calculateReadTime(string $content): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($content)) / 150));
    }
}
