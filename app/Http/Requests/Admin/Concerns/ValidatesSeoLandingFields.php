<?php

namespace App\Http\Requests\Admin\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesSeoLandingFields
{
    /**
     * Normalize slug and boolean fields prior to validation.
     */
    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('slug_en')) {
            $slugEn = $this->input('slug_en');
            if (is_string($slugEn)) {
                $trimmed = trim($slugEn);
                $updates['slug_en'] = $trimmed === '' ? null : clean_slug($trimmed);
            }
        }

        if ($this->has('slug_ar')) {
            $slugAr = $this->input('slug_ar');
            if (is_string($slugAr)) {
                $trimmed = trim($slugAr);
                $updates['slug_ar'] = $trimmed === '' ? null : arabic_slug($trimmed);
            }
        }

        if ($this->has('is_active') && ! is_bool($this->input('is_active')) && $this->input('is_active') !== null) {
            $parsed = filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $updates['is_active'] = $parsed;
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * Build shared validation rules for creating or updating an SEO landing entity.
     *
     * @return array<string, mixed>
     */
    protected function seoLandingRules(string $table, ?int $ignoreId = null, bool $isUpdate = false): array
    {
        $nameRule = $isUpdate ? 'sometimes|required|string|max:255' : 'required|string|max:255';

        return [
            'name_ar' => $nameRule,
            'name_en' => $nameRule,
            'slug_en' => [
                'nullable',
                'string',
                'max:191',
                Rule::unique($table, 'slug_en')->ignore($ignoreId),
            ],
            'slug_ar' => [
                'nullable',
                'string',
                'max:191',
                Rule::unique($table, 'slug_ar')->ignore($ignoreId),
            ],
            'seo_title_en' => 'nullable|string|max:255',
            'seo_title_ar' => 'nullable|string|max:255',
            'meta_description_en' => 'nullable|string',
            'meta_description_ar' => 'nullable|string',
            'hero_intro_en' => 'nullable|string',
            'hero_intro_ar' => 'nullable|string',
            'how_it_works_en' => 'nullable|string',
            'how_it_works_ar' => 'nullable|string',
            'usage_tips_en' => 'nullable|string',
            'usage_tips_ar' => 'nullable|string',
            'pairs_well_with' => 'nullable|array',
            'pairs_well_with.*.ingredient_id' => 'required|integer|exists:active_ingredients,id',
            'pairs_well_with.*.reason_en' => 'required|string',
            'pairs_well_with.*.reason_ar' => 'required|string',
            'avoid_mixing_with' => 'nullable|array',
            'avoid_mixing_with.*.ingredient_id' => 'nullable|integer|exists:active_ingredients,id',
            'avoid_mixing_with.*.name_en' => 'required_without:avoid_mixing_with.*.ingredient_id|nullable|string|max:255',
            'avoid_mixing_with.*.name_ar' => 'required_without:avoid_mixing_with.*.ingredient_id|nullable|string|max:255',
            'avoid_mixing_with.*.reason_en' => 'required|string',
            'avoid_mixing_with.*.reason_ar' => 'required|string',
            'featured_products' => 'nullable|array',
            'featured_products.*.product_id' => 'required|integer|exists:products,id',
            'featured_products.*.badge_en' => 'required|string|max:100',
            'featured_products.*.badge_ar' => 'required|string|max:100',
            'routine_steps' => 'nullable|array',
            'routine_steps.*.step_number' => 'required|integer|min:1',
            'routine_steps.*.step_label_en' => 'required|string|max:255',
            'routine_steps.*.step_label_ar' => 'required|string|max:255',
            'routine_steps.*.product_id' => 'required|integer|exists:products,id',
            'faqs_en' => 'nullable|array',
            'faqs_en.*.question' => 'required|string',
            'faqs_en.*.answer' => 'required|string',
            'faqs_ar' => 'nullable|array',
            'faqs_ar.*.question' => 'required|string',
            'faqs_ar.*.answer' => 'required|string',
            'is_active' => 'nullable|boolean',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',
        ];
    }
}
