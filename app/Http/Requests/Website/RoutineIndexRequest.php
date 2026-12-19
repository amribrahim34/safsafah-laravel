<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;

class RoutineIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ids are not checked against the tables: a stale id from a saved quiz should give an empty list, not an error.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'skinTypeIds' => 'nullable|array|max:20',
            'skinTypeIds.*' => 'integer',
            'skinConcernIds' => 'nullable|array|max:20',
            'skinConcernIds.*' => 'integer',
            'target' => 'nullable|string|in:skin,hair',
            'search' => 'nullable|string|max:255',
            'limit' => 'nullable|integer|min:1|max:50',
        ];
    }
}
