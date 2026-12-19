<?php

namespace App\Http\Resources\Concerns;

use Illuminate\Http\Request;

/**
 * The routine JSON shared by the website and the mobile app. Each API passes its own product
 * resource class, so a product looks the same as everywhere else in that API.
 *
 * @mixin \App\Models\Routine
 */
trait FormatsRoutine
{
    /**
     * The card version: no step details, only what a list needs.
     *
     * @return array<string, mixed>
     */
    protected function routineSummary(): array
    {
        return [
            'id' => $this->id,
            'nameEn' => $this->name_en,
            'nameAr' => $this->name_ar,
            'slugEn' => $this->slug_en,
            'slugAr' => $this->slug_ar,
            'target' => $this->target,
            'heroIntroEn' => $this->hero_intro_en,
            'heroIntroAr' => $this->hero_intro_ar,
            'expectedResultsEn' => $this->expected_results_en,
            'expectedResultsAr' => $this->expected_results_ar,
            'stepsCount' => (int) ($this->steps_count ?? $this->steps->count()),
            'totalPrice' => $this->totalPrice(),
            // Up to three product photos for a card; a plain accessor, so a list costs no extra queries.
            'previewImages' => $this->steps
                ->filter(fn ($step) => $step->product !== null)
                ->unique('product_id')
                ->map(fn ($step) => $step->product->image_url)
                ->filter()
                ->take(3)
                ->values()
                ->all(),
            'skinTypes' => $this->skinTypes->map(fn ($t) => $this->attributeLink($t))->values()->all(),
            'skinConcerns' => $this->skinConcerns->map(fn ($c) => $this->attributeLink($c))->values()->all(),
            'isIndexable' => $this->is_indexable,
            'updatedAt' => $this->updated_at,
        ];
    }

    /**
     * The full version: editorial text, do/don't lists, FAQs and every step with its product.
     *
     * @param  class-string<\Illuminate\Http\Resources\Json\JsonResource>  $productResource
     * @return array<string, mixed>
     */
    protected function routineDetail(Request $request, string $productResource): array
    {
        return array_merge($this->routineSummary(), [
            'seoTitleEn' => $this->seo_title_en,
            'seoTitleAr' => $this->seo_title_ar,
            'metaDescriptionEn' => $this->meta_description_en,
            'metaDescriptionAr' => $this->meta_description_ar,
            'dosEn' => $this->dos_en ?? [],
            'dosAr' => $this->dos_ar ?? [],
            'dontsEn' => $this->donts_en ?? [],
            'dontsAr' => $this->donts_ar ?? [],
            'faqsEn' => $this->faqs_en ?? [],
            'faqsAr' => $this->faqs_ar ?? [],
            'steps' => $this->steps
                ->filter(fn ($step) => $step->product !== null)
                ->map(fn ($step) => [
                    'position' => $step->position,
                    'stepLabelEn' => $step->step_label_en,
                    'stepLabelAr' => $step->step_label_ar,
                    'period' => $step->period,
                    'frequency' => $step->frequency,
                    'timesPerWeek' => $step->times_per_week,
                    'amountEn' => $step->amount_en,
                    'amountAr' => $step->amount_ar,
                    'instructionsEn' => $step->instructions_en,
                    'instructionsAr' => $step->instructions_ar,
                    'waitMinutes' => $step->wait_minutes,
                    'warningEn' => $step->warning_en,
                    'warningAr' => $step->warning_ar,
                    'isOptional' => (bool) $step->is_optional,
                    'product' => (new $productResource($step->product))->toArray($request),
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributeLink(mixed $attribute): array
    {
        return [
            'id' => $attribute->id,
            'nameEn' => $attribute->name_en,
            'nameAr' => $attribute->name_ar,
            'target' => $attribute->target ?? 'skin',
        ];
    }
}
