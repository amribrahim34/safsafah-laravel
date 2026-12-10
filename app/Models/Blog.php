<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\TracksSlugHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Blog extends Model
{
    use HasFactory;
    use TracksSlugHistory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const DEFAULT_AUTHOR_NAME = 'Amr Ibrahim';

    protected $table = 'blogs';

    protected $attributes = [
        'author_name' => self::DEFAULT_AUTHOR_NAME,
        'status'      => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'title_ar',
        'title_en',
        'content_ar',
        'content_en',
        'slug',
        'seo_title',
        'meta_description',
        'author_name',
        'status',
        'featured_image',
        'og_image',
        'read_time',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    private function resolveMediaUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://', '/'])) {
            return $path;
        }

        return asset('storage/' . $path);
    }

    public function getFeaturedImageUrlAttribute(): ?string
    {
        return $this->resolveMediaUrl($this->featured_image);
    }

    public function getOgImageUrlAttribute(): ?string
    {
        return $this->resolveMediaUrl($this->og_image) ?? $this->featured_image_url;
    }

    public function blogCategories()
    {
        return $this->belongsToMany(BlogCategory::class, 'blog_blog_category');
    }

    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isPublic(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    protected function slugHistoryColumns(): array
    {
        return ['slug' => null];
    }
}
