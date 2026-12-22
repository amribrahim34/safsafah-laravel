<?php

namespace App\Http\Resources\Website;

use App\Http\Resources\Concerns\FormatsProductMedia;
use App\Support\ProductSeoTitle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    use FormatsProductMedia;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nameAr' => $this->name_ar,
            'nameEn' => $this->name_en,
            'slugAr' => $this->slug_ar,
            'slugEn' => $this->slug_en,
            'descriptionAr' => $this->description_ar,
            'descriptionEn' => $this->description_en,
            // Only the product page shows these, so listings don't carry them.
            'faqsAr' => $this->when($this->shouldIncludeMedia($request), fn () => $this->faqs_ar ?? []),
            'faqsEn' => $this->when($this->shouldIncludeMedia($request), fn () => $this->faqs_en ?? []),
            // Null until both short names are saved; the page then keeps its current title.
            'seoTitleAr' => $this->when($this->shouldIncludeMedia($request), fn () => ProductSeoTitle::title($this->resource)),
            'seoNameEn' => $this->when($this->shouldIncludeMedia($request), fn () => $this->seo_name_en),
            'metaDescriptionAr' => $this->when($this->shouldIncludeMedia($request), fn () => $this->meta_description_ar),
            'categories' => CategoryResource::collection($this->categories),
            'brand'=> new BrandResource($this->brand),
            'activeIngredients'=> ActiveIngredientResource::collection($this->activeIngredients),
            'productType' => $this->product_type ?? 'skin',
            'skinTypes'=> SkinTypeResource::collection($this->attributesFor($this->skinTypes, 'skin')),
            'skinConcerns'=> SkinConcernResource::collection($this->attributesFor($this->skinConcerns, 'skin')),
            'hairTypes'=> SkinTypeResource::collection($this->attributesFor($this->skinTypes, 'hair')),
            'hairConcerns'=> SkinConcernResource::collection($this->attributesFor($this->skinConcerns, 'hair')),
            'brandId' => $this->brand_id,
            'price' => $this->price,
            'originalPrice' => $this->price,
            'discount' => $this->discount,
            'discountPercentage' => $this->discount_percentage,
            'finalPrice' => $this->final_price,
            'image' => $this->resolvePrimaryImageUrl(),
            'images' => $this->resolvePublicImages(),
            'video_url' => filled($this->video_url) ? $this->video_url : null,
            'media' => $this->when(
                $this->shouldIncludeMedia($request),
                fn () => $this->resolvePublicMedia()
            ),
            'sku' => $this->sku,
            'gtin' => filled($this->gtin) ? $this->gtin : null,
            'inStock' => (bool) $this->is_available,
            'rating' => round($this->rating ?? 0, 1),
            'isInWishlist' => $this->is_in_wishlist,
            "isRecommended" => $this->is_recommended ?? false,
            'ratingCount' => $this->rating_count,
            'updated_at' => $this->updated_at,
        ];
    }

    /** Skin values or hair values only; rows from before the split count as skin. */
    private function attributesFor($items, string $target)
    {
        return collect($items)->filter(fn ($item) => ($item->target ?? 'skin') === $target)->values();
    }
}
