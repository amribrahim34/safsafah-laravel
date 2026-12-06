<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeoLandingDetailResource extends JsonResource
{
    public function __construct(mixed $resource, private array $hydrated = [])
    {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slugEn' => $this->slug_en,
            'slugAr' => $this->slug_ar,
            'nameEn' => $this->name_en,
            'nameAr' => $this->name_ar,
            'seoTitleEn' => $this->seo_title_en,
            'seoTitleAr' => $this->seo_title_ar,
            'metaDescriptionEn' => $this->meta_description_en,
            'metaDescriptionAr' => $this->meta_description_ar,
            'heroIntroEn' => $this->hero_intro_en,
            'heroIntroAr' => $this->hero_intro_ar,
            'howItWorksEn' => $this->how_it_works_en,
            'howItWorksAr' => $this->how_it_works_ar,
            'usageTipsEn' => $this->usage_tips_en,
            'usageTipsAr' => $this->usage_tips_ar,
            'faqsEn' => $this->faqs_en ?? [],
            'faqsAr' => $this->faqs_ar ?? [],
            'isActive' => (bool) ($this->is_active ?? true),
            'productsCount' => (int) ($this->products_count ?? $this->products()->count()),
            'isIndexable' => $this->is_indexable,
            'featuredProducts' => $this->formatFeaturedProducts($request),
            'routineSteps' => $this->formatRoutineSteps($request),
            'pairsWellWith' => $this->formatPairsWellWith(),
            'avoidMixingWith' => $this->formatAvoidMixingWith(),
            'updated_at' => $this->updated_at,
        ];
    }

    private function formatFeaturedProducts(Request $request): array
    {
        return collect($this->hydrated['featured_products'] ?? [])
            ->map(fn (array $item): array => [
                'badgeEn' => $item['badge_en'],
                'badgeAr' => $item['badge_ar'],
                'product' => (new ProductResource($item['product']))->toArray($request),
            ])
            ->values()
            ->all();
    }

    private function formatRoutineSteps(Request $request): array
    {
        return collect($this->hydrated['routine_steps'] ?? [])
            ->map(fn (array $item): array => [
                'stepNumber' => $item['step_number'],
                'stepLabelEn' => $item['step_label_en'],
                'stepLabelAr' => $item['step_label_ar'],
                'product' => (new ProductResource($item['product']))->toArray($request),
            ])
            ->values()
            ->all();
    }

    private function formatPairsWellWith(): array
    {
        return collect($this->hydrated['pairs_well_with'] ?? [])
            ->map(fn (array $item): array => [
                'ingredientId' => $item['ingredient_id'],
                'reasonEn' => $item['reason_en'],
                'reasonAr' => $item['reason_ar'],
                'ingredient' => $this->formatIngredientLink($item['ingredient']),
            ])
            ->values()
            ->all();
    }

    private function formatAvoidMixingWith(): array
    {
        return collect($this->hydrated['avoid_mixing_with'] ?? [])
            ->map(fn (array $item): array => [
                'ingredientId' => $item['ingredient_id'],
                'nameEn' => $item['name_en'],
                'nameAr' => $item['name_ar'],
                'reasonEn' => $item['reason_en'],
                'reasonAr' => $item['reason_ar'],
                'ingredient' => $item['ingredient'] ? $this->formatIngredientLink($item['ingredient']) : null,
            ])
            ->values()
            ->all();
    }

    private function formatIngredientLink(mixed $ingredient): array
    {
        return [
            'id' => $ingredient->id,
            'slugEn' => $ingredient->slug_en,
            'slugAr' => $ingredient->slug_ar,
            'nameEn' => $ingredient->name_en,
            'nameAr' => $ingredient->name_ar,
            'isIndexable' => $ingredient->is_indexable,
        ];
    }
}
