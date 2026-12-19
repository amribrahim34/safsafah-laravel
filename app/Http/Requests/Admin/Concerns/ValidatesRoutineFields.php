<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\Routine;
use App\Models\RoutineStep;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Support\CareTarget;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

trait ValidatesRoutineFields
{
    /** Normalize slugs and the active flag before validation, like the other landing pages. */
    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('slug_en') && is_string($this->input('slug_en'))) {
            $trimmed = trim($this->input('slug_en'));
            $updates['slug_en'] = $trimmed === '' ? null : clean_slug($trimmed);
        }

        if ($this->has('slug_ar') && is_string($this->input('slug_ar'))) {
            $trimmed = trim($this->input('slug_ar'));
            $updates['slug_ar'] = $trimmed === '' ? null : arabic_slug($trimmed);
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
     * @return array<string, mixed>
     */
    protected function routineRules(?int $ignoreId = null, bool $isUpdate = false): array
    {
        $nameRule = $isUpdate ? 'sometimes|required|string|max:255' : 'required|string|max:255';

        return [
            'name_en' => $nameRule,
            'name_ar' => $nameRule,
            'slug_en' => ['nullable', 'string', 'max:191', Rule::unique('routines', 'slug_en')->ignore($ignoreId)],
            'slug_ar' => ['nullable', 'string', 'max:191', Rule::unique('routines', 'slug_ar')->ignore($ignoreId)],
            'target' => ['sometimes', 'string', Rule::in(CareTarget::ATTRIBUTE_TARGETS)],
            'seo_title_en' => 'nullable|string|max:255',
            'seo_title_ar' => 'nullable|string|max:255',
            'meta_description_en' => 'nullable|string',
            'meta_description_ar' => 'nullable|string',
            'hero_intro_en' => 'nullable|string',
            'hero_intro_ar' => 'nullable|string',
            'expected_results_en' => 'nullable|string|max:255',
            'expected_results_ar' => 'nullable|string|max:255',
            'dos_en' => 'nullable|array|max:12',
            'dos_en.*' => 'required|string|max:500',
            'dos_ar' => 'nullable|array|max:12',
            'dos_ar.*' => 'required|string|max:500',
            'donts_en' => 'nullable|array|max:12',
            'donts_en.*' => 'required|string|max:500',
            'donts_ar' => 'nullable|array|max:12',
            'donts_ar.*' => 'required|string|max:500',
            'faqs_en' => 'nullable|array',
            'faqs_en.*.question' => 'required|string',
            'faqs_en.*.answer' => 'required|string',
            'faqs_ar' => 'nullable|array',
            'faqs_ar.*.question' => 'required|string',
            'faqs_ar.*.answer' => 'required|string',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'skin_type_ids' => 'nullable|array',
            'skin_type_ids.*' => 'integer|exists:skin_types,id',
            'skin_concern_ids' => 'nullable|array',
            'skin_concern_ids.*' => 'integer|exists:skin_concerns,id',
            // The order of this list is the order of the steps.
            'steps' => ($isUpdate ? 'sometimes|' : '').'required|array|min:1|max:12',
            'steps.*.product_id' => 'required|integer|exists:products,id',
            'steps.*.step_label_en' => 'nullable|string|max:255',
            'steps.*.step_label_ar' => 'nullable|string|max:255',
            'steps.*.period' => ['required', Rule::in(RoutineStep::PERIODS)],
            'steps.*.frequency' => ['required', Rule::in(RoutineStep::FREQUENCIES)],
            'steps.*.times_per_week' => 'nullable|integer|min:1|max:6',
            'steps.*.amount_en' => 'nullable|string|max:255',
            'steps.*.amount_ar' => 'nullable|string|max:255',
            'steps.*.instructions_en' => 'nullable|string|max:2000',
            'steps.*.instructions_ar' => 'nullable|string|max:2000',
            'steps.*.wait_minutes' => 'nullable|integer|min:1|max:240',
            'steps.*.warning_en' => 'nullable|string|max:1000',
            'steps.*.warning_ar' => 'nullable|string|max:1000',
            'steps.*.is_optional' => 'nullable|boolean',
        ];
    }

    /** Cross-field rules: "N times a week" needs N, and types and concerns must fit the routine's target. */
    protected function validateRoutineRelations(Validator $validator, ?Routine $existing = null): void
    {
        $validator->after(function (Validator $validator) use ($existing): void {
            foreach ((array) $this->input('steps', []) as $index => $step) {
                if (($step['frequency'] ?? null) === 'times_per_week' && empty($step['times_per_week'])) {
                    $validator->errors()->add("steps.{$index}.times_per_week", 'Set how many times a week.');
                }
            }

            if (! CareTarget::columnsReady()) {
                return;
            }

            $target = $this->input('target', $existing?->target ?? CareTarget::SKIN);

            $wrongTypes = SkinType::query()
                ->whereIn('id', (array) $this->input('skin_type_ids', []))
                ->where('target', '!=', $target)
                ->exists();
            if ($wrongTypes) {
                $validator->errors()->add('skin_type_ids', "Every type must be a {$target} type.");
            }

            $wrongConcerns = SkinConcern::query()
                ->whereIn('id', (array) $this->input('skin_concern_ids', []))
                ->where('target', '!=', $target)
                ->exists();
            if ($wrongConcerns) {
                $validator->errors()->add('skin_concern_ids', "Every concern must be a {$target} concern.");
            }
        });
    }
}
