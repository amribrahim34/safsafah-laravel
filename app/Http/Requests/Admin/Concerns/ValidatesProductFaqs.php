<?php

namespace App\Http\Requests\Admin\Concerns;

trait ValidatesProductFaqs
{
    /**
     * FAQs are optional, but every entry needs both a question and an answer.
     *
     * @return array<string, mixed>
     */
    protected function faqRules(): array
    {
        $rules = [];

        foreach (['faqs_ar', 'faqs_en'] as $field) {
            $rules[$field] = 'nullable|array|max:20';
            $rules["{$field}.*.question"] = 'required|string|max:500';
            $rules["{$field}.*.answer"] = 'required|string|max:3000';
        }

        return $rules;
    }
}
