<?php

namespace App\Http\Resources\Admin\Concerns;

trait FormatsAdminSeoLandingResource
{
    /**
     * Format shared SEO landing fields for admin API responses.
     *
     * @return array<string, mixed>
     */
    protected function formatAdminSeoLandingFields(): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug_ar' => $this->slug_ar,
            'slug_en' => $this->slug_en,
            'seo_title_ar' => $this->seo_title_ar,
            'seo_title_en' => $this->seo_title_en,
            'meta_description_ar' => $this->meta_description_ar,
            'meta_description_en' => $this->meta_description_en,
            'hero_intro_ar' => $this->hero_intro_ar,
            'hero_intro_en' => $this->hero_intro_en,
            'how_it_works_ar' => $this->how_it_works_ar,
            'how_it_works_en' => $this->how_it_works_en,
            'usage_tips_ar' => $this->usage_tips_ar,
            'usage_tips_en' => $this->usage_tips_en,
            'pairs_well_with' => $this->pairs_well_with ?? [],
            'avoid_mixing_with' => $this->avoid_mixing_with ?? [],
            'featured_products' => $this->featured_products ?? [],
            'routine_steps' => $this->routine_steps ?? [],
            'faqs_ar' => $this->faqs_ar ?? [],
            'faqs_en' => $this->faqs_en ?? [],
            'is_active' => (bool) ($this->is_active ?? true),
            'products_count' => (int) ($this->products_count ?? $this->products()->count()),
            'is_indexable' => $this->is_indexable,
            'product_ids' => $this->whenLoaded(
                'products',
                fn () => $this->products->pluck('id')->values()->all()
            ),
            'products' => $this->whenLoaded(
                'products',
                fn () => $this->products->map(fn ($product) => [
                    'id' => $product->id,
                    'name_ar' => $product->name_ar,
                    'name_en' => $product->name_en,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'image_url' => $product->image_url,
                    'brand' => $product->brand?->only(['id', 'name_ar', 'name_en']),
                ])->values()->all()
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
