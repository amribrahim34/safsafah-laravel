<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoutineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug_ar' => $this->slug_ar,
            'slug_en' => $this->slug_en,
            'target' => $this->target,
            'seo_title_ar' => $this->seo_title_ar,
            'seo_title_en' => $this->seo_title_en,
            'meta_description_ar' => $this->meta_description_ar,
            'meta_description_en' => $this->meta_description_en,
            'hero_intro_ar' => $this->hero_intro_ar,
            'hero_intro_en' => $this->hero_intro_en,
            'expected_results_ar' => $this->expected_results_ar,
            'expected_results_en' => $this->expected_results_en,
            'dos_ar' => $this->dos_ar ?? [],
            'dos_en' => $this->dos_en ?? [],
            'donts_ar' => $this->donts_ar ?? [],
            'donts_en' => $this->donts_en ?? [],
            'faqs_ar' => $this->faqs_ar ?? [],
            'faqs_en' => $this->faqs_en ?? [],
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'steps_count' => (int) ($this->steps_count ?? $this->steps()->count()),
            'is_indexable' => $this->is_indexable,
            'skin_type_ids' => $this->whenLoaded('skinTypes', fn () => $this->skinTypes->pluck('id')->values()->all()),
            'skin_concern_ids' => $this->whenLoaded('skinConcerns', fn () => $this->skinConcerns->pluck('id')->values()->all()),
            'skin_types' => $this->whenLoaded('skinTypes', fn () => $this->skinTypes->map->only(['id', 'name_ar', 'name_en'])->values()->all()),
            'skin_concerns' => $this->whenLoaded('skinConcerns', fn () => $this->skinConcerns->map->only(['id', 'name_ar', 'name_en'])->values()->all()),
            'steps' => $this->whenLoaded('steps', fn () => $this->steps->map(fn ($step) => [
                'id' => $step->id,
                'position' => $step->position,
                'product_id' => $step->product_id,
                'product' => $step->product ? [
                    'id' => $step->product->id,
                    'name_ar' => $step->product->name_ar,
                    'name_en' => $step->product->name_en,
                    'sku' => $step->product->sku,
                    'price' => $step->product->price,
                    'image_url' => $step->product->image_url,
                    'brand' => $step->product->brand?->only(['id', 'name_ar', 'name_en']),
                ] : null,
                'step_label_ar' => $step->step_label_ar,
                'step_label_en' => $step->step_label_en,
                'period' => $step->period,
                'frequency' => $step->frequency,
                'times_per_week' => $step->times_per_week,
                'amount_ar' => $step->amount_ar,
                'amount_en' => $step->amount_en,
                'instructions_ar' => $step->instructions_ar,
                'instructions_en' => $step->instructions_en,
                'wait_minutes' => $step->wait_minutes,
                'warning_ar' => $step->warning_ar,
                'warning_en' => $step->warning_en,
                'is_optional' => (bool) $step->is_optional,
            ])->values()->all()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
