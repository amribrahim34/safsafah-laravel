<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BlogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'titleAr'          => $this->title_ar,
            'titleEn'          => $this->title_en,
            'contentAr'        => $this->content_ar,
            'contentEn'        => $this->content_en,
            'slug'             => $this->slug,
            'seoTitle'         => $this->seo_title,
            'metaDescription'  => $this->meta_description,
            'authorName'       => $this->author_name,
            'featuredImageUrl' => $this->featured_image_url,
            'ogImageUrl'       => $this->og_image_url,
            'readTime'         => $this->read_time,
            'publishedAt'      => $this->published_at,
            'categories'       => BlogCategoryResource::collection($this->whenLoaded('blogCategories')),
            'createdAt'        => $this->created_at,
            'updatedAt'        => $this->updated_at,
            'updated_at'       => $this->updated_at,
        ];
    }
}
